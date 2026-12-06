<?php
/**
 * Shared receipt logic: one place for the numbers so the screen receipt,
 * the PDF and the WhatsApp message always agree.
 */

function receipt_config(): array {
    static $cfg = null;
    if ($cfg === null) $cfg = require __DIR__ . '/../config/whatsapp.php';
    return $cfg;
}

function receipt_token(int $id, int $tid): string {
    return substr(hash_hmac('sha256', "$id|$tid", receipt_config()['link_secret']), 0, 24);
}

function receipt_token_valid(int $id, int $tid, ?string $k): bool {
    return is_string($k) && hash_equals(receipt_token($id, $tid), $k);
}

/** Absolute public link to a receipt (page, or PDF when $pdf = true). */
function receipt_url(int $id, int $tid, bool $pdf = false): string {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $base   = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $base . "/receipt?id=$id&tid=$tid&k=" . receipt_token($id, $tid) . ($pdf ? '&format=pdf' : '');
}

/** Absolute public link to the receipt as a PNG image (this is what WhatsApp should receive). */
function receipt_image_url(int $id, int $tid): string {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $base   = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $base . "/receipt?id=$id&tid=$tid&k=" . receipt_token($id, $tid) . '&format=png';
}

/** Turn 0803..., 803..., +234803... into 234803... (digits only). Returns null if invalid. */
function normalize_phone(?string $raw): ?string {
    $d = preg_replace('/\D+/', '', (string)$raw);
    if ($d === '') return null;
    $cc = receipt_config()['country_code'];
    if (strpos($d, '00') === 0)              $d = substr($d, 2);
    elseif (strpos($d, '0') === 0)           $d = $cc . substr($d, 1);
    elseif (strlen($d) === 10)               $d = $cc . $d;
    $len = strlen($d);
    if ($len < 11 || $len > 15) return null;
    if (strpos($d, $cc) === 0 && $len !== strlen($cc) + 10) return null; // Nigerian numbers: 234 + 10 digits
    return $d;
}

/** Everything a receipt needs, or null if the record does not exist. */
function get_receipt_data(PDO $conn, int $id, int $tid): ?array {
    $st = $conn->prepare("SELECT te.*, c.fullname AS customer_name, c.phone AS customer_phone
                          FROM transportation_expenses te
                          LEFT JOIN customers_tbl c ON c.id = te.customer_id
                          WHERE te.id = ? AND te.transportation_id = ?");
    $st->execute([$id, $tid]);
    $person = $st->fetch(PDO::FETCH_ASSOC);
    if (!$person) return null;

    $st = $conn->prepare("SELECT * FROM transportation WHERE id = ?");
    $st->execute([$tid]);
    $transport = $st->fetch(PDO::FETCH_ASSOC);
    if (!$transport) return null;

    $st = $conn->prepare("SELECT SUM(surviving_animal) FROM transportation_expenses WHERE transportation_id = ?");
    $st->execute([$tid]);
    $totalSurviving = (int)$st->fetchColumn();

    $costPerAnimal = $totalSurviving > 0 ? ((float)$transport['driver_amount']) / $totalSurviving : 0.0;
    $surviving     = (int)$person['surviving_animal'];
    $expected      = round($costPerAnimal * $surviving, 2);
    $paid          = round((float)$person['total'], 2);
    $balance       = round($expected - $paid, 2);

    $name  = trim($person['customer_name'] ?: $person['fullname'] ?: 'Valued Customer');
    $phone = $person['customer_phone'] ?: $person['phone'];

    if ($balance > 0.5)       { $status = 'BALANCE DUE'; $statusKey = 'due'; }
    elseif ($balance < -0.5)  { $status = 'OVERPAID';    $statusKey = 'over'; }
    else                      { $status = 'PAID IN FULL'; $statusKey = 'paid'; }

    return [
        'id' => $id, 'tid' => $tid,
        'receipt_no'   => sprintf('BMT-%04d-%05d', $tid, $id),
        'issued'       => date('d M Y'),
        'trip_date'    => !empty($transport['date_record']) ? date('d M Y', strtotime($transport['date_record'])) : '',
        'customer'     => $name,
        'phone'        => $phone,
        'transport'    => $transport,
        'total_animal' => (int)$person['total_animal'],
        'death_animal' => (int)$person['death_animal'],
        'surviving'    => $surviving,
        'cost_per'     => round($costPerAnimal, 2),
        'expected'     => $expected,
        'payments'     => [
            (float)$person['first_payment'],
            (float)$person['second_payment'],
            (float)$person['third_payment'],
        ],
        'paid'         => $paid,
        'balance'      => $balance,
        'status'       => $status,
        'status_key'   => $statusKey,
    ];
}

function naira(float $n): string { return '₦' . number_format($n, 2); }

/** Render receipt HTML. $pdf = true gives the dompdf-safe variant (DejaVu font for the ₦ sign). */
function render_receipt_html(array $r, bool $pdf = false): string {
    $cfg = receipt_config();
    $biz = $cfg['business'];
    ob_start();
    require __DIR__ . '/../views/receipt_document.php';
    return ob_get_clean();
}

/** Generate the receipt as PDF bytes. */
function render_receipt_pdf(array $r): string {
    require_once __DIR__ . '/../vendor/autoload.php';
    $opts = new \Dompdf\Options();
    $opts->set('defaultFont', 'DejaVu Sans');
    $opts->set('isRemoteEnabled', false);
    $dompdf = new \Dompdf\Dompdf($opts);
    $dompdf->loadHtml(render_receipt_html($r, true), 'UTF-8');
    $dompdf->setPaper('A5', 'portrait');
    $dompdf->render();
    return $dompdf->output();
}

/* ------------------------------------------------------------------ *
 *  PNG receipt (drawn with PHP GD – no Imagick / Ghostscript needed)
 * ------------------------------------------------------------------ */

/**
 * Find TrueType fonts that contain the naira sign (₦).
 * To force a font, set 'png_font' and 'png_font_bold' (full paths) in config/whatsapp.php.
 */
function receipt_png_fonts(): array {
    static $found = null;
    if ($found !== null) return $found;

    $cfg  = receipt_config();
    $root = __DIR__ . '/..';

    $regular = [
        $cfg['png_font'] ?? '',
        "$root/assets/fonts/DejaVuSans.ttf",
        "$root/vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf",
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/TTF/DejaVuSans.ttf',
        'C:/Windows/Fonts/segoeui.ttf',
        'C:/Windows/Fonts/arial.ttf',
        '/System/Library/Fonts/Supplemental/Arial.ttf',
    ];
    $bold = [
        $cfg['png_font_bold'] ?? '',
        "$root/assets/fonts/DejaVuSans-Bold.ttf",
        "$root/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf",
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        'C:/Windows/Fonts/segoeuib.ttf',
        'C:/Windows/Fonts/arialbd.ttf',
        '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
    ];
    $pick = function (array $list) {
        foreach ($list as $p) if ($p !== '' && is_readable($p)) return $p;
        return null;
    };
    $reg = $pick($regular);
    if ($reg === null) {
        throw new RuntimeException("No TrueType font found for PNG receipts. Copy DejaVuSans.ttf and DejaVuSans-Bold.ttf into /assets/fonts/ "
            . "or set 'png_font' and 'png_font_bold' in config/whatsapp.php.");
    }
    return $found = ['regular' => $reg, 'bold' => $pick($bold) ?: $reg];
}

/** Suggested file name for the PNG, e.g. Receipt-BMT-0103-00045.png */
function receipt_png_filename(array $r): string {
    return 'Receipt-' . $r['receipt_no'] . '.png';
}

/** Generate the receipt as PNG bytes (same content and look as the PDF/HTML receipt). */
function render_receipt_png(array $r, int $width = 900): string {
    if (!function_exists('imagettftext') || !function_exists('imagepng')) {
        throw new RuntimeException('PHP GD with FreeType support is required for PNG receipts.');
    }
    $fonts = receipt_png_fonts();
    $biz   = receipt_config()['business'];
    $t     = $r['transport'];

    $W = $width; $pad = 48;
    $im = imagecreatetruecolor($W, 3200);
    imageantialias($im, true);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));

    $hex = function (string $h) use ($im) {
        $h = ltrim($h, '#');
        return imagecolorallocate($im, hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)));
    };
    // text width in pixels
    $tw = function (string $s, float $px, bool $bold = false) use ($fonts) {
        $b = imagettfbbox($px * 0.75, 0, $bold ? $fonts['bold'] : $fonts['regular'], $s);
        return abs($b[2] - $b[0]);
    };
    // draw text; $y is the baseline; align l|r|c; $maxW shortens long text with an ellipsis
    $txt = function ($x, $y, string $s, float $px, string $color, bool $bold = false, string $align = 'l', ?int $maxW = null)
           use ($im, $fonts, $hex, $tw) {
        if ($maxW !== null && $tw($s, $px, $bold) > $maxW) {
            while (mb_strlen($s) > 1 && $tw($s . '…', $px, $bold) > $maxW) $s = mb_substr($s, 0, -1);
            $s .= '…';
        }
        $w = $tw($s, $px, $bold);
        if ($align === 'r') $x -= $w; elseif ($align === 'c') $x -= $w / 2;
        imagettftext($im, $px * 0.75, 0, (int)round($x), (int)round($y), $hex($color), $bold ? $fonts['bold'] : $fonts['regular'], $s);
        return $w;
    };
    // small upper-case label with letter spacing
    $spaced = function ($x, $y, string $s, float $px, string $color, string $align = 'l') use ($txt, $tw) {
        $s = mb_strtoupper($s); $gap = 2.2; $chars = mb_str_split($s); $total = 0; $ws = [];
        foreach ($chars as $ch) { $w = ($ch === ' ') ? $px * 0.35 : $tw($ch, $px); $ws[] = $w; $total += $w + $gap; }
        $total -= $gap;
        if ($align === 'r') $x -= $total; elseif ($align === 'c') $x -= $total / 2;
        foreach ($chars as $i => $ch) { if ($ch !== ' ') $txt($x, $y, $ch, $px, $color); $x += $ws[$i] + $gap; }
    };
    $rect = function ($x1, $y1, $x2, $y2, string $color) use ($im, $hex) {
        imagefilledrectangle($im, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $hex($color));
    };
    $pill = function ($x1, $y1, $x2, $y2, string $border, string $fill) use ($im, $hex) {
        $draw = function ($a, $b, $c, $d, $col) use ($im) {
            $rad = (int)(($d - $b) / 2);
            imagefilledrectangle($im, $a + $rad, $b, $c - $rad, $d, $col);
            imagefilledellipse($im, $a + $rad, $b + $rad, $rad * 2, $rad * 2, $col);
            imagefilledellipse($im, $c - $rad, $b + $rad, $rad * 2, $rad * 2, $col);
        };
        $draw((int)$x1, (int)$y1, (int)$x2, (int)$y2, $hex($border));
        $draw((int)$x1 + 2, (int)$y1 + 2, (int)$x2 - 2, (int)$y2 - 2, $hex($fill));
    };

    $colors = ['paid' => ['#0f7b4b', '#e6f4ec'], 'due' => ['#b45309', '#fdf1e1'], 'over' => ['#1d4ed8', '#e8effd']];
    [$sc, $sbg] = $colors[$r['status_key']] ?? $colors['paid'];
    $green = '#0b3d2e'; $gray = '#6b7280'; $ink = '#1f2937'; $line = '#e5e7eb';
    $right = $W - $pad;

    // ---- header -------------------------------------------------------
    $rect(0, 0, $W, 116, $green);
    $txt($pad, 58, (string)$biz['name'], 30, '#ffffff', true, 'l', $W - 2 * $pad - 270);
    $txt($pad, 90, (string)$biz['tagline'], 16, '#b7d9c9');
    $spaced($right, 48, 'Payment receipt', 14, '#b7d9c9', 'r');
    $txt($right, 88, (string)$r['receipt_no'], 24, '#ffffff', true, 'r');
    $rect(0, 116, $W, 122, '#c9a227');

    // ---- receipt details ---------------------------------------------
    $y = 170;
    $spaced($pad, $y, 'Receipt details', 14, $gray);
    $y += 14;
    $meta = [
        ['Received from', $r['customer']],
        ['Date issued',   $r['issued']],
    ];
    if (!empty($r['trip_date'])) $meta[] = ['Trip date', $r['trip_date']];
    $meta[] = ['Driver',    $t['driver_name'] ?: 'N/A'];
    $meta[] = ['Motor No.', $t['bossno'] ?: 'N/A'];
    if (!empty($t['yan_waju'])) $meta[] = ['Yan Waju', $t['yan_waju']];
    foreach ($meta as [$label, $value]) {
        $y += 36;
        $txt($pad, $y, $label, 17, $gray);
        $txt($pad + 250, $y, (string)$value, 17, $ink, true, 'l', $right - ($pad + 250));
    }

    // ---- animals & charges -------------------------------------------
    $y += 52;
    $spaced($pad, $y, 'Animals & charges', 14, $gray);
    $y += 30;
    $spaced($pad, $y, 'Description', 12, $gray);
    $spaced($right - 170, $y, 'Qty', 12, $gray, 'r');
    $spaced($right, $y, 'Amount', 12, $gray, 'r');
    $y += 12;
    $rect($pad, $y, $right, $y + 1, $green);
    $rect($pad, $y + 1, $right, $y + 2, $green);
    $row = function (string $desc, ?string $qty, string $amount) use (&$y, $txt, $rect, $pad, $right, $ink, $line) {
        $y += 38;
        $txt($pad, $y, $desc, 17, $ink, false, 'l', $right - $pad - 330);
        if ($qty !== null) $txt($right - 170, $y, $qty, 17, $ink, false, 'r');
        $txt($right, $y, $amount, 17, $ink, false, 'r');
        $rect($pad, $y + 14, $right, $y + 14, $line);
    };
    $row('Animals loaded', (string)$r['total_animal'], '–');
    if ($r['death_animal'] > 0) $row('Deaths', (string)$r['death_animal'], '–');
    $row('Surviving animals @ ' . naira($r['cost_per']) . ' each', (string)$r['surviving'], naira($r['expected']));

    // ---- payments received -------------------------------------------
    $y += 52;
    $spaced($pad, $y, 'Payments received', 14, $gray);
    $y += 12;
    $rect($pad, $y, $right, $y + 1, $green);
    $rect($pad, $y + 1, $right, $y + 2, $green);
    $ord = ['1st Payment', '2nd Payment', '3rd Payment'];
    $any = false;
    foreach ($r['payments'] as $i => $p) {
        if ($p <= 0) continue;
        $any = true;
        $y += 38;
        $txt($pad, $y, $ord[$i], 17, $ink);
        $txt($right, $y, naira($p), 17, $ink, false, 'r');
        $rect($pad, $y + 14, $right, $y + 14, $line);
    }
    if (!$any) {
        $y += 38;
        $txt($pad, $y, 'No payment recorded yet', 17, $gray);
        $rect($pad, $y + 14, $right, $y + 14, $line);
    }

    // ---- totals ------------------------------------------------------
    $y += 46;
    $txt($pad, $y, 'Amount due', 18, $ink);
    $txt($right, $y, naira($r['expected']), 18, $ink, false, 'r');
    $y += 18;
    $rect($pad, $y, $right, $y + 1, $green);
    $rect($pad, $y + 1, $right, $y + 2, $green);
    $y += 40;
    $txt($pad, $y, 'Total paid', 23, $ink, true);
    $txt($right, $y, naira($r['paid']), 23, $ink, true, 'r');

    // ---- balance box -------------------------------------------------
    $y += 34;
    $boxTop = $y; $boxH = 100;
    $rect($pad, $boxTop, $right, $boxTop + $boxH, $sbg);
    $rect($pad, $boxTop, $pad + 7, $boxTop + $boxH, $sc);
    $label = $r['status'];
    $bw = $tw($label, 17, true) + 48;
    $pill($pad + 32, $boxTop + 28, $pad + 32 + $bw, $boxTop + 72, $sc, $sbg);
    $txt($pad + 32 + $bw / 2, $boxTop + 57, $label, 17, $sc, true, 'c');
    if ($r['status_key'] === 'due')       $balText = 'Balance: ' . naira($r['balance']);
    elseif ($r['status_key'] === 'over')  $balText = 'Overpaid: ' . naira(abs($r['balance']));
    else                                  $balText = 'Balance: ' . naira(0);
    $txt($right - 26, $boxTop + 59, $balText, 24, $sc, true, 'r');
    $y = $boxTop + $boxH;

    // ---- footer ------------------------------------------------------
    $y += 52;
    $dash = $hex('#d1d5db');
    for ($x = $pad; $x < $right; $x += 12) imageline($im, $x, $y, min($x + 6, $right), $y, $dash);
    $y += 44;
    $txt($W / 2, $y, 'Thank you for your patronage.', 18, $green, true, 'c');
    $contact = trim(($biz['address'] ?? '') . ' ' . (!empty($biz['phone']) ? '· ' . $biz['phone'] : ''));
    if ($contact !== '') { $y += 30; $txt($W / 2, $y, $contact, 15, $gray, false, 'c', $W - 2 * $pad); }
    $y += 30;
    $txt($W / 2, $y, 'This is a computer-generated receipt and is valid without a signature.', 14, $gray, false, 'c', $W - 2 * $pad);
    $height = $y + 36;

    $out = imagecrop($im, ['x' => 0, 'y' => 0, 'width' => $W, 'height' => $height]);
    imagedestroy($im);
    ob_start();
    imagepng($out, null, 6);
    imagedestroy($out);
    return ob_get_clean();
}