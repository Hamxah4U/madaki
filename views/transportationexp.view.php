<?php
require_once __DIR__ . '/../model/receipt_helper.php';
  require_once 'model/Database.php';    
  require 'partials/security.php'; 
  require 'partials/header.php';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    require 'controllers/404.php';
    exit();
}

$transport_id = (int)$_GET['id'];

$stmt = $db->conn->prepare("SELECT
    te.*,
    m.name,
    t.amount_per_animal,
    c.fullname AS customer_name,
    c.phone AS customer_phone,
    ta.price AS animalPrice,
    status_id, m3.name AS m3name
  FROM transportation_expenses te
  LEFT JOIN market_3 m3 ON m3.id = te.market_kudu
  JOIN transportation t
    ON t.id = te.transportation_id
  LEFT JOIN customers_tbl c
    ON c.id = te.customer_id
  LEFT JOIN market_2 m
    ON m.id = te.market
  LEFT JOIN `transportation_animals` ta
    ON ta.transportation_id = t.id
    AND ta.animal_id = te.animal_id
  WHERE te.transportation_id = :id
  ORDER BY te.market
");
$stmt->execute(['id' => $transport_id]);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

$transport_id = (int)$_GET['id'];
$stmt = $db->conn->prepare("SELECT u.Fullname AS agentname, u.Phone AS agentphone, t.agent, t.deliverydate, t.balance, t.first_payment, t.second_payment, t.third_payment, yan_waju, amount_per_animal, t.driver_name, t.bossno, t.driver_amount,other_cost FROM transportation_expenses te
    LEFT JOIN transportation t ON t.id = te.transportation_id
    LEFT JOIN users_tbl u ON u.userID = t.agent 
    WHERE transportation_id = :id LIMIT 1");
$stmt->execute(['id' => $transport_id]);
$driverInfo = $stmt->fetch(PDO::FETCH_ASSOC);

//total exp
$stmt_exp = $db->conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_exp FROM expenses WHERE `status` = 'exp' AND `driver_id` = :id");
$stmt_exp->execute(['id' => $transport_id]);
$expenses = $stmt_exp->fetch(PDO::FETCH_ASSOC);

//Other exp
$stmt_exp_other = $db->conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_other_exp, id FROM expenses WHERE `status` = 'other_exp' AND `driver_id` = :id");
$stmt_exp_other->execute(['id' => $transport_id]);
$expenses_other = $stmt_exp_other->fetch(PDO::FETCH_ASSOC);

$grandTotal = ($expenses['total_exp'] ?? 0) + ($driverInfo['driver_amount'] ?? 0) + ($driverInfo['other_cost'] ?? 0);
$subGrandTotal =  ($grandTotal) - (($expenses_other['total_other_exp'] ?? 0));

$editMode = false;
$editData = null;

if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];

    $stmt = $db->conn->prepare("
            SELECT * FROM transportation_expenses
            WHERE id = :id
        ");
    $stmt->execute(['id' => $edit_id]);
    $editData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($editData) {
        $editMode = true;
    } else {
        echo "<script>alert('Record not found for editing');</script>";
    }
}

// ---------------------------------------------------------------
// Animals + prices registered for THIS driver (transportation_animals).
// Built once here and reused in the first row and in the "Add Person" row.
// Must stay AFTER the $editData block so the saved animal can be preselected.
// ---------------------------------------------------------------
$animalStmt = $db->conn->prepare(
  "SELECT d.deptID, d.Department, ta.price
   FROM transportation_animals ta
   JOIN department_tbl d ON d.deptID = ta.animal_id
   WHERE ta.transportation_id = :id
   ORDER BY d.Department"
);
$animalStmt->execute(['id' => $transport_id]);
$driverAnimals = $animalStmt->fetchAll(PDO::FETCH_ASSOC);

$animalOptions = '<option value="">-- select animal --</option>';
foreach ($driverAnimals as $a) {
  $selected = ($editData['animal_id'] ?? '') == $a['deptID'] ? 'selected' : '';
  $animalOptions .= sprintf(
    '<option value="%d" data-price="%s" %s>%s</option>',
    $a['deptID'],
    (float)$a['price'],
    $selected,
    htmlspecialchars($a['Department'])
  );
}

// Market lists (loaded once, reused in the first row and the "Add Person" template)
$markets2 = $db->query("SELECT * FROM `market_2` ORDER BY `name`")->fetchAll(PDO::FETCH_ASSOC);
$markets3 = $db->query("SELECT * FROM `market_3` WHERE `status` = 'active' ORDER BY `name`")->fetchAll(PDO::FETCH_ASSOC);

$isAgent = ($_SESSION['role'] == 'Agent');
$ro = ($_SESSION['role'] == 'Agent') ? 'readonly' : '';

?>

<?php
if (isset($_POST['save'])) {

    // Look up the price for this driver + animal (never trust the posted value)
    $priceStmt = $db->conn->prepare(
        "SELECT price FROM transportation_animals
         WHERE transportation_id = :tid AND animal_id = :aid"
    );
    $getAnimalPrice = function ($animalId) use ($priceStmt, $transport_id) {
        if (empty($animalId)) return null;
        $priceStmt->execute(['tid' => $transport_id, 'aid' => (int)$animalId]);
        $p = $priceStmt->fetchColumn();
        return $p !== false ? (float)$p : null;
    };

    // UPDATE (single row edit)
    if (!empty($_POST['edit_id'])) {
        $animalId = !empty($_POST['animal'][0]) ? (int)$_POST['animal'][0] : null;

        $stmt = $db->conn->prepare("UPDATE transportation_expenses SET
                fullname = :fullname,
                customer_id = :customer_id,
                total_animal = :total_animal,
                death_animal = :death_animal,
                first_payment = :first_payment,
                second_payment = :second_payment,
                third_payment = :third_payment,
                market = :market,
                market_kudu = :market_kudu,
                animal_id = :animal_id,
                animal_price = :animal_price
                WHERE id = :id");

        $stmt->execute([
            'fullname'       => $_POST['fullname'][0],
            'customer_id'    => $_POST['fullname'][0], 
            'total_animal'   => $_POST['total_animal'][0],
            'death_animal'   => $_POST['death_animal'][0],
            'first_payment'  => $_POST['first_payment'][0],
            'second_payment' => $_POST['second_payment'][0],
            'third_payment'  => $_POST['third_payment'][0],
            'market'         => $_POST['market'][0],
            'market_kudu'    => !empty($_POST['market_kudu'][0]) ? (int)$_POST['market_kudu'][0] : null,
            'animal_id'      => $animalId,
            'animal_price'   => $getAnimalPrice($animalId),
            'id'             => $_POST['edit_id'],
        ]);
        logUserActivity('UPDATE', 'transportation_expenses table', "Updated expense for Transportation ID: $transport_id");

    } else {
        // INSERT (one or many rows)
        $stmt = $db->conn->prepare("INSERT INTO transportation_expenses
                (total_animal, transportation_id, fullname, death_animal, first_payment, second_payment, third_payment, market, market_kudu, customer_id, animal_id, animal_price)
                VALUES
                (:total_animal, :tid, :fullname, :death, :first, :second, :third, :market, :market_kudu, :customer_id, :animal_id, :animal_price)");

        foreach ($_POST['fullname'] as $key => $name) {
            if (empty($name)) continue;

            $animalId = !empty($_POST['animal'][$key]) ? (int)$_POST['animal'][$key] : null;

            $stmt->execute([
                'total_animal' => $_POST['total_animal'][$key] ?? null,
                'tid'          => $transport_id,
                'fullname'     => $name,
                'death'        => $_POST['death_animal'][$key] ?? null,
                'first'        => $_POST['first_payment'][$key] ?? null,
                'second'       => $_POST['second_payment'][$key] ?? null,
                'third'        => $_POST['third_payment'][$key] ?? null,
                'market'       => $_POST['market'][$key] ?? null,
                'market_kudu'  => !empty($_POST['market_kudu'][$key]) ? (int)$_POST['market_kudu'][$key] : null,
                'customer_id'  => $name,
                'animal_id'    => $animalId,
                'animal_price' => $getAnimalPrice($animalId),
            ]);

            logUserActivity('CREATE', 'transportation_expenses table', "New customer: $name.");
        }
    }
    echo "
            <script>
            document.addEventListener('DOMContentLoaded', function(){
                const Toast = Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2000
                });

                Toast.fire({
                    icon: 'success',
                    title: 'Record saved successfully'
                });

                setTimeout(function(){
                    window.location.href='?id=" . $transport_id . "';
                }, 2000);
            });
            </script>
            ";

    echo "<script>location.href='?id=" . $transport_id . "';</script>";
}

// next and Previous record
$currentId = $_GET['id'];
$prevStmt = $db->conn->prepare("SELECT id FROM transportation WHERE id < ? ORDER BY id DESC LIMIT 1");
$prevStmt->execute([$currentId]);
$prev = $prevStmt->fetch(PDO::FETCH_ASSOC);

$nextStmt = $db->conn->prepare("SELECT id FROM transportation WHERE id > ? ORDER BY id ASC LIMIT 1");
$nextStmt->execute([$currentId]);
$next = $nextStmt->fetch(PDO::FETCH_ASSOC);
?>

<style>
/* 1) Driver info table (#headArea): stays compact and wraps to fit the screen.
      #peopleTable (the entry form at the top) is intentionally NOT touched. */
#headArea table.table{ width:100%; table-layout:auto; font-size:.8rem; }
#headArea table.table th,
#headArea table.table td{ white-space:normal!important; word-break:break-word; padding:.35rem .4rem; vertical-align:middle; }
#headArea table.table .btn{ font-size:.7rem; padding:.15rem .4rem; margin:1px 0; }
#printArea .print-header h3{ font-size:1.2rem; }

/* 2) Every other report table behaves like the entry form table:
      content stays on one line and the table scrolls inside the content area
      (the page itself never overflows). */
#printArea .table-responsive{ overflow-x:auto; -webkit-overflow-scrolling:touch; }
#printArea .table-responsive table.table{ font-size:.8rem; }
#printArea .table-responsive table.table th,
#printArea .table-responsive table.table td{ white-space:nowrap; padding:.35rem .5rem; vertical-align:middle; }
#printArea .table-responsive table.table td strong{ font-size:inherit; }
#printArea .table-responsive table.table .btn{ font-size:.7rem; padding:.15rem .4rem; margin:1px 0; }
#printArea tfoot tr{ font-size:.9rem!important; }

/* 3) Let the report area use the full width of the content area (no side gaps).
      Only #printArea is overridden; #headArea (driver info) keeps its own sizing. */
#printArea{
  width:100%!important;
  max-width:none!important;
  margin-left:0!important;
  margin-right:0!important;
  padding-left:0!important;
  padding-right:0!important;
}
#printGroupMarket{ width:100%; }
#printGroupMarket table.table{ width:100%; margin-bottom:1rem; }

/* 4) MOBILE: driver info table keeps each value on one line and scrolls sideways
      instead of breaking words letter by letter. Desktop is unchanged. */
@media (max-width: 768px) {
  #headArea .table-responsive{ overflow-x:auto; -webkit-overflow-scrolling:touch; }
  #headArea .table-responsive table.table{ width:max-content; min-width:100%; }
  #headArea .table-responsive table.table th,
  #headArea .table-responsive table.table td{
    white-space:nowrap!important;
    word-break:normal!important;
  }
  #headArea .table-responsive table.table .d-flex span{ margin-right:14px; }
}
</style>

<div id="wrapper">
  <?php require 'partials/sidebar.php' ?>

  <div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
      <?php require 'partials/nav.php'; ?>
      
      <div class="container-fluid">
        <div>
          <div class="form-area no-print table-responsive">
            <form action="" method="POST">
              <input type="hidden" name="edit_id" value="<?= $editData['id'] ?? '' ?>">
              <table class="table table-striped text-nowrap" id="peopleTable">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Full Name</th>
                    <th>Market</th>
                    <th>Market 2</th>
                    <th>Animal</th>
                    <th>No. of Animal</th>
                    <th>Death</th>
                    <th>Surviving</th>
                    <th>1st</th>
                    <th>2nd</th>
                    <th>3rd</th>
                    <th>Total</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody id="tableBody">
                  <tr>
                    <td>1</td>
                    <td>
                      <input type="text" class="form-control" hidden>
                      <select name="fullname[]" class="form-control select-customers" required <?= $ro ?> >
                         <option value="">--select--</option>
                         <?php
                          $stmtc = $db->query("SELECT * FROM `customers_tbl` WHERE `status` = 'active' ORDER BY `fullname` ");
                          $rowCs = $stmtc->fetchAll();
                          foreach($rowCs as $rowC) : ?>
                            <option value="<?= $rowC['id'] ?>" <?= ($editData['fullname'] ?? '') == $rowC['id'] ? 'selected' : '' ?>>
                              <?= htmlspecialchars($rowC['fullname']) ?>
                            </option>
                          <?php endforeach ?>
                      </select>
                      <?php if ($_SESSION['role'] == 'Admin'): ?>
                      <button type="button" class="btn btn-sm btn-outline-success mt-1 quickAddCustomerBtn">+ New customer</button>
                      <?php endif ?>
                    </td>
                    <td>
                      <select name="market[]" class="form-control select-market" required>
                        <option value="">--select--</option>
                        <?php foreach ($markets2 as $market2): ?>
                        <option value="<?= $market2['id'] ?>" <?= ($editData['market'] ?? '') == $market2['id'] ? 'selected' : '' ?>>
                          <?= htmlspecialchars($market2['name']) ?>
                        </option>
                        <?php endforeach ?>
                      </select>
                    </td>
                    <td>
                      <select name="market_kudu[]" class="form-control select-market">
                        <option value="">--select--</option>
                        <?php foreach ($markets3 as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= ($editData['market_kudu'] ?? '') == $m['id'] ? 'selected' : '' ?>>
                          <?= htmlspecialchars($m['name']) ?>
                        </option>
                        <?php endforeach ?>
                      </select>
                    </td>
                    <td>
                      <select name="animal[]" class="form-control animal-select w-100"><?= $animalOptions ?></select>
                      <input type="text" name="animal_tp_cost[]" class="form-control animal-text w-100 mt-1" placeholder="Price (₦)" value="<?= $editData['animal_price'] ?? '' ?>" readonly>
                    </td>
                    <td><input type="number" name="total_animal[]" style="width: 66px;" value="<?= $editData['total_animal'] ?? '' ?>" class="form-control" <?= $ro ?>></td>
                    <td><input type="number" name="death_animal[]" style="width: 66px;" value="<?= $editData['death_animal'] ?? '' ?>" class="form-control"></td>
                    <td><input type="number" name="surviving_animal[]" style="width: 66px;" value="<?= $editData['surviving_animal'] ?? '' ?>" class="form-control" <?= $ro ?>></td>
                    <td><input type="number" name="first_payment[]" style="width: 85px;" value="<?= $editData['first_payment'] ?? '' ?>" class="form-control"></td>
                    <td><input type="number" name="second_payment[]" style="width: 85px;" value="<?= $editData['second_payment'] ?? '' ?>" class="form-control"></td>
                    <td><input type="number" name="third_payment[]" style="width: 85px;" value="<?= $editData['third_payment'] ?? '' ?>" class="form-control"></td>
                    <td><input type="number" name="total[]" style="width: 86px;" value="<?= $editData['total'] ?? '' ?>" class="form-control" <?= $ro ?>></td>
                    <td><button style="width: 32px;" type="button" class="btn btn-danger removeRow">X</button></td>
                  </tr>
                </tbody>
              </table>
              <?php if ($_SESSION['role'] == 'Admin'): ?>
                <?php if (!$editMode): ?>
                  <button type="button" class="btn btn-success" id="addRow">Add Person</button>
                 
                <?php endif; ?>
                <button type="submit" name="save" class="btn <?= $editMode ? 'btn-info' : 'btn-primary' ?>">
                  <?= $editMode ? 'Update' : 'Submit' ?>
                </button>
              <?php elseif ($_SESSION['role'] == 'Agent' && $editMode): ?>
                <button type="submit" name="save" class="btn btn-info">Update</button>
              <?php endif; ?>
            </form>
            <br />
            <div class="d-flex gap-2">
              <?php if($prev): ?>
                <a href="/transportationexp?id=<?= $prev['id'] ?>" class="btn btn-info">Prev. Motor</a>&nbsp;
              <?php else: ?>
                <button class="btn btn-info" disabled>Prev. Motor</button>&nbsp;
              <?php endif; ?>

              <?php if($next): ?>
                <a href="/transportationexp?id=<?= $next['id'] ?>" class="btn btn-primary">Next Motor</a>&nbsp;
              <?php else: ?>
                <button class="btn btn-primary" disabled>Next Motor</button>&nbsp;
              <?php endif; ?>
            </div>
          </div>
          <div class="mb-3">
            <br>
            <button class="btn btn-secondary" onclick="printDiv('printArea')">Print all</button> |
            <button class="btn btn-dark" onclick="printHead('headArea')">Print head</button>
            <button class="btn btn-success" onclick="sendAllReceiptsViaAPI(<?= $transport_id ?>)">
                <i class="fab fa-whatsapp"></i> Send All Receipts on WhatsApp
            </button>
           
          </div>

          <?php
            $currentEditId = $_GET['edit'] ?? null;
            $totalDeath = 0;
            $totalSurviving = 0;
            $totalFirst = 0;
            $totalSecond = 0;
            $totalThird = 0;
            $totalPaid = 0;
            $total_animal = 0;
            $total_remain_bal = 0;

            foreach ($records as $row) {
                $totalDeath += (int)$row['death_animal'];
                $totalSurviving += (int)$row['surviving_animal'];
                $totalFirst += (float)$row['first_payment'];
                $totalSecond += (float)$row['second_payment'];
                $totalThird += (float)$row['third_payment'];
                $totalPaid += (float)$row['total'];
                $total_animal += (int)$row['total_animal'];
                $total_remain_bal += ((float)$row['amount_per_animal'] * (int)$row['surviving_animal']) - (float)$row['total'];
            }

            $costPerAnimal = 0;
            if ($totalSurviving > 0) {
                $costPerAnimal = $driverInfo['driver_amount'] / $totalSurviving;
            }
          ?>
          <div class="print-container" id="printArea">
            <div class="print-container" id="headArea">
              <div class="print-header">
                <h3>BASHIR MADAKI TRANSPORTATION RECORD</h3>
                <small><?= date('d M Y') ?></small>
              </div>

              <div class="table-responsive">
              <table class="table table-bordered text-nowrap mb-3" width="100%">
                <tr>
                  <th colspan="6"><a href="/edittransportation?id=<?= $_GET['id'] ?>" class="btn btn-info no-print">Edit Driver Info.</a></th>
                </tr>
                <tr>
                  <th>Driver</th>
                  <td><?= !empty($driverInfo['driver_name']) ? $driverInfo['driver_name'] : '' ?></td>
                  <th>Yan waju</th>
                  <td><?= !empty($driverInfo['yan_waju']) ? $driverInfo['yan_waju'] : '' ?></td>
                  <th>General Grand Total </th>
                  <td>&#8358;<?= number_format($grandTotal) ?></td>
                </tr>
                <tr>
                  <th>Total Transportation Cost</th>
                  <td>
                    &#8358;<?= !empty($driverInfo['driver_amount']) ? number_format($driverInfo['driver_amount']) : '0.00' ?>
                    <?php echo (!empty($driverInfo['other_cost'])) ? ' + (₦' . number_format($driverInfo['other_cost']) . ')' : ''; ?>
                  </td>
                  <th>Cost Per Animal</th>
                  <td>
                    &#8358;<?= !empty($driverInfo['amount_per_animal']) ? number_format($driverInfo['amount_per_animal']) : '0.00' ?>
                  </td>
                  <th>Expenses</th>
                  <td>&#8358;<?= number_format($expenses_other['total_other_exp'] ?? 0) ?></td>
                </tr>
                <tr>
                  <th>Total Surviving Animals</th>
                  <td><?= $totalSurviving ?></td>
                  <th>Total Death</th>
                  <td><?= number_format($totalDeath) ?></td>
                  <th>Expected Return</th>
                  <td>&#8358;<?= number_format($subGrandTotal) ?></td>
                </tr>
                <tr>
                  <th>Other Balance</th>
                  <td>
                    <?php
                        $c = $expenses_other['total_other_exp'] ?? 0;
                        $a = !empty($driverInfo['amount_per_animal']) ? (float)$driverInfo['amount_per_animal'] : (0) ;
                        $b = $a * $totalSurviving;
                        $bal = $b - $c; 
                    ?>
                    &#8358;<?= number_format($bal) ?>
                  </td>
                  <th>Other Paid Balance</th>
                  <td colspan="3">
                    ₦<?php
                        $exp = $expenses_other['total_other_exp'] ?? 0;
                        $other_paid = $totalPaid - $exp;
                        echo  number_format($other_paid) ? number_format($other_paid) : '0.00';
                    ?>
                  </td>
                </tr>
                <tr>
                  <th>Deposits</th>
                  <td colspan="5">
                    <div class="d-flex justify-content-between">
                      <span><strong>1st:</strong> ₦<?= number_format($driverInfo['first_payment'] ?? 0) ?></span>
                      <span><strong>2nd:</strong> ₦<?= number_format($driverInfo['second_payment'] ?? 0) ?></span>
                      <span><strong>3rd:</strong> ₦<?= number_format($driverInfo['third_payment'] ?? 0) ?></span>
                      <span><strong>Remaining Bal.</strong> ₦<?= number_format($driverInfo['balance'] ?? 0) ?></span>
                    </div>
                  </td>
                </tr>
                <tr>
                  <th>Agent</th>
                  <td><?= $driverInfo['agentname'] ?? '' ?></td>
                  <th>Delivery Date</th>
                  <td><?= $driverInfo['deliverydate'] ?? '' ?></td>
                  <th>Agent Phone</th>
                  <td><?= $driverInfo['agentphone'] ?? '' ?></td>
                </tr>
              </table>
              </div>
            </div>
            
            <div id="printGroupMarket" class="table-responsive">
            <table class="table table-bordered text-nowrap">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Names</th>
                    <th>Total Animal</th>
                    <th>Animal Type</th>
                    <th>Market kudu</th> 
                    <th>Death</th>
                    <th>Surviving</th>
                    <th>Expected Amount</th>
                    <th>1st</th>
                    <th>2nd</th>
                    <th>3rd</th>
                    <th>Total Paid</th>
                    <th>Balance</th>
                    <th class="no-print">Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                    $totalExpectedAmount = 0;
                    $balance = 0;
                    $newBal = 0;
                    $previousMarket = null;

                    $marketExpected = 0;
                    $marketPaid = 0;
                    $marketBalance = 0;
                    $marketAnimals = 0;
                    $marketDeath = 0;
                    $marketSurviving = 0;
                    $marketFirst = 0;
                    $marketSecond = 0;
                    $marketThird = 0;

                    $nameSummary = [];
                    $nameRecords = [];

                    foreach ($records as $i => $row):
                        $name = $row['fullname'];
                        $nameRecords[$name][] = $row;

                        if (!isset($nameSummary[$name])) {
                            $nameSummary[$name] = [
                                'count' => 0,
                                'total_animal' => 0,
                                'death' => 0,
                                'surviving' => 0,
                                'expected' => 0,
                                'first' => 0,
                                'second' => 0,
                                'third' => 0,
                                'paid' => 0,
                                'balance' => 0
                            ];
                        }

                        $expectedAmount = $row['animalPrice'] * $row['surviving_animal'];
                        $rowBalance = $expectedAmount - $row['total'];

                        $nameSummary[$name]['count']++;
                        $nameSummary[$name]['total_animal'] += $row['total_animal'];
                        $nameSummary[$name]['death'] += $row['death_animal'];
                        $nameSummary[$name]['surviving'] += $row['surviving_animal'];
                        $nameSummary[$name]['expected'] += $expectedAmount;
                        $nameSummary[$name]['first'] += $row['first_payment'];
                        $nameSummary[$name]['second'] += $row['second_payment'];
                        $nameSummary[$name]['third'] += $row['third_payment'];
                        $nameSummary[$name]['paid'] += $row['total'];
                        $nameSummary[$name]['balance'] += $rowBalance;

                        if ($previousMarket !== null && $previousMarket !== $row['name']):  
                  ?>
                  <tr style="background:#ffeeba; font-weight:bold;" data-market-group="<?= htmlspecialchars($previousMarket, ENT_QUOTES) ?>">
                    <td colspan="2">Subtotal (<?= $previousMarket ?>)</td>
                    <td><?= $marketAnimals ?></td>
                    <td></td>
                    <td></td>
                    <td><?= $marketDeath ?></td>
                    <td><?= $marketSurviving ?></td>
                    <td>₦<?= number_format($marketExpected) ?></td>
                    <td>₦<?= number_format($marketFirst) ?></td>
                    <td>₦<?= number_format($marketSecond) ?></td>
                    <td>₦<?= number_format($marketThird) ?></td>
                    <td>₦<?= number_format($marketPaid) ?></td>
                    <td>₦<?= number_format($marketBalance) ?></td>
                    <td></td>
                  </tr>

                  <?php
                        $marketExpected = $marketPaid = $marketBalance = 0;
                        $marketAnimals = $marketDeath = $marketSurviving = 0;
                        $marketFirst = $marketSecond = $marketThird = 0;
                    endif;

                    if ($previousMarket !== $row['name']):
                  ?>
                  <tr class="table-dark text-primary">
                    <td colspan="14"><strong>
                        <button type="button" class="btn btn-dark btn-sm printGroupBtn no-print" onclick="printMarketSection('<?= htmlspecialchars($row['name'] ?? 'No Market', ENT_QUOTES) ?>')">Print</button>
                       Market: <?= $row['name'] ?? 'No Market' ?>
                      </strong>
                    </td>
                  </tr>
                  <?php
                        $previousMarket = $row['name'];
                    endif;

                    $totalExpectedAmount += $expectedAmount;
                    $balance = round($expectedAmount - $row['total']);
                    $newBal += $balance;

                    $isOverpaid = $row['total'] > $expectedAmount;

                    $marketExpected += $expectedAmount;
                    $marketPaid += $row['total'];
                    $marketBalance += $balance;
                    $marketAnimals += $row['total_animal'];
                    $marketDeath += $row['death_animal'];
                    $marketSurviving += $row['surviving_animal'];
                    $marketFirst += $row['first_payment'];
                    $marketSecond += $row['second_payment'];
                    $marketThird += $row['third_payment'];

                    $rowClass = '';
                    if ($currentEditId == $row['id']) {
                        $rowClass = 'table-danger';
                    } elseif ($balance == 0) {
                        $rowClass = 'table-success';
                    } elseif ($isOverpaid) {
                        $rowClass = 'overpaid';
                    }
                  ?>

                  <tr class="<?= $rowClass ?>" data-market-group="<?= htmlspecialchars($row['name'] ?? 'No Market', ENT_QUOTES) ?>">
                    <td><?= $i + 1 ?></td>
                    <td><?= $row['customer_name'] ?></td>
                    <td><?= $row['total_animal'] ?></td>
                    <td>
                      <?php
                        $type = $db->conn->prepare("SELECT * FROM `department_tbl` WHERE deptID = :id");
                        $type->execute(['id' => $row['animal_id']]);
                        $animalType = $type->fetch(PDO::FETCH_ASSOC);
                      ?>
                      <?= $animalType ? htmlspecialchars($animalType['Department']) : 'Unknown' ?>
                    </td>
                    <td><?= htmlspecialchars($row['m3name'] ?? '') ?></td>
                    <td><?= $row['death_animal'] ?></td>
                    <td><?= $row['surviving_animal'] ?></td>
                    <td><strong class="text-danger"><?= number_format($expectedAmount) ?></strong></td>
                    <td><?= number_format($row['first_payment']) ?></td>
                    <td><?= number_format($row['second_payment']) ?></td>
                    <td><?= number_format($row['third_payment']) ?></td>
                    <td><strong class="text-danger"><?= number_format($row['total']) ?></strong></td>
                    <td>
                      <?php if ($balance > 0): ?>
                      <span class="text-warning"><?= number_format($balance) ?> Remaining</span>
                      <?php elseif ($balance < 0): ?>
                      <span class="text-success"><?= number_format(abs($balance)) ?> Over</span>
                      <?php else: ?>
                      <span class="text-primary">Cleared</span>
                      <?php endif; ?>
                    </td>
                    <td class="no-print">
                      <?php if ($_SESSION['role'] == 'Admin' || $_SESSION['role'] == 'Agent'): ?>
                      <button class="btn btn-sm btn-info receiptBtn" 
                        data-id="<?= $row['id'] ?>"
                        data-phone="<?= $row['phone'] ?>" 
                        data-tid="<?= $transport_id ?>" 
                        data-toggle="modal"
                        data-target="#receiptModal">
                        Receipt
                      </button>
                      <button class="btn btn-sm btn-success" onclick="shareOnWhatsApp('<?= $row['id'] ?>', '<?= $transport_id ?>', '<?= htmlspecialchars($row['customer_phone'] ?? $row['phone']) ?>', '<?= htmlspecialchars($row['customer_name'] ?? $row['fullname']) ?>', '<?= receipt_token((int)$row['id'], (int)$transport_id) ?>')">
                          <i class="fab fa-whatsapp"></i> WhatsApp
                      </button>
                      <?php if($row['status_id'] == 1 && $_SESSION['role'] == 'Agent') : ?>
                      <a href="?id=<?= $transport_id ?>&edit=<?= $row['id'] ?>" class="btn btn-sm btn-primary">Receive Money</a>
                      <?php elseif($_SESSION['role'] == 'Admin') : ?>
                      <a href="?id=<?= $transport_id ?>&edit=<?= $row['id'] ?>" class="btn btn-sm btn-primary">Edit</a>
                      <?php  endif?>
                      <?php endif ?>

                      <?php if ($_SESSION['role'] == 'Admin'): ?>
                      <a href="/delete-exp?id=<?= $row['id'] ?>&tid=<?= $transport_id ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this record?')">Delete</a>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>

                  <tr style="background:#ffeeba; font-weight:bold;" data-market-group="<?= htmlspecialchars($previousMarket ?? '', ENT_QUOTES) ?>">
                    <td colspan="2">Subtotal (<?= $previousMarket ?>)</td>
                    <td><?= $marketAnimals ?></td>
                    <td></td>
                    <td></td>
                    <td><?= $marketDeath ?></td>
                    <td><?= $marketSurviving ?></td>
                    <td><?= number_format($marketExpected) ?></td>
                    <td>₦<?= number_format($marketFirst) ?></td>
                    <td>₦<?= number_format($marketSecond) ?></td>
                    <td>₦<?= number_format($marketThird) ?></td>
                    <td>₦<?= number_format($marketPaid) ?></td>
                    <td>₦<?= number_format($marketBalance) ?></td>
                    <td></td>
                  </tr>
                </tbody>

                <tfoot>
                  <tr style="background:#f1f1f1; font-weight:bold; color:red; font-size: 20px; font-weight: bold; font-family: Arial, sans-serif;">
                    <td colspan="2"><strong>TOTAL</strong></td>
                    <td><?= $total_animal ?></td>
                    <td></td>
                    <td></td>
                    <td><?= $totalDeath ?></td>
                    <td><?= $totalSurviving ?></td>
                    <td>₦<?= number_format($totalExpectedAmount, 2) ?></td>
                    <td>₦<?= number_format($totalFirst) ?></td>
                    <td>₦<?= number_format($totalSecond) ?></td>
                    <td>₦<?= number_format($totalThird) ?></td>
                    <td>₦<?= number_format($totalPaid) ?></td>
                    <td>₦<?= number_format($newBal) ?></td>
                    <td></td>
                  </tr>

                  <tr>
                    <td colspan="14">&nbsp;</td>
                  </tr>
                  <tr class="bg-primary text-white">
                    <td colspan="14"><strong>Duplicate Names Details (Across Markets)</strong></td>
                  </tr>

                  <?php foreach ($nameRecords as $name => $rows): ?>
                  <?php if (count($rows) > 1): ?>
                  
                  <tr class="bg-secondary text-white" data-duplicate-group="<?= htmlspecialchars($name, ENT_QUOTES) ?>">
                    <td colspan="14">
                      <button type="button" class="btn btn-dark btn-sm printDuplicate no-print" onclick="printDuplicateSection('<?= htmlspecialchars($name, ENT_QUOTES) ?>')">Print</button>
                    </td>
                  </tr>
                  <?php
                    $tAnimal = $tDeath = $tSurviving = 0;
                    $tExpected = $tFirst = $tSecond = $tThird = $tPaid = $tBalance = 0;
                  ?>

                  <?php foreach ($rows as $i => $row):
                        $expected = $row['animalPrice'] * $row['surviving_animal'];
                        $balance = $expected - $row['total'];

                        $tAnimal += $row['total_animal'];
                        $tDeath += $row['death_animal'];
                        $tSurviving += $row['surviving_animal'];
                        $tExpected += $expected;
                        $tFirst += $row['first_payment'];
                        $tSecond += $row['second_payment'];
                        $tThird += $row['third_payment'];
                        $tPaid += $row['total'];
                        $tBalance += $balance;
                  ?>

                  <tr data-duplicate-group="<?= htmlspecialchars($name, ENT_QUOTES) ?>">
                    <td><?= $i + 1 ?></td>
                    <td><?= $row['name'] ?> (Market)</td>
                    <td><?= $row['total_animal'] ?></td>
                    <td>
                      <?php
                        $type = $db->conn->prepare("SELECT * FROM `department_tbl` WHERE deptID = :id");
                        $type->execute(['id' => $row['animal_id']]);
                        $animalType = $type->fetch(PDO::FETCH_ASSOC);
                      ?>
                      <?= $animalType ? htmlspecialchars($animalType['Department']) : 'Unknown' ?>
                    </td>
                    <td><?= htmlspecialchars($row['m3name'] ?? '') ?></td>
                    <td><?= $row['death_animal'] ?></td>
                    <td><?= $row['surviving_animal'] ?></td>
                    <td><?= number_format($expected) ?></td>
                    <td><?= number_format($row['first_payment']) ?></td>
                    <td><?= number_format($row['second_payment']) ?></td>
                    <td><?= number_format($row['third_payment']) ?></td>
                    <td><?= number_format($row['total']) ?></td>
                    <td>
                      <?php if ($balance > 0): ?>
                      <span class="text-warning"><?= number_format($balance) ?> Remaining</span>
                      <?php elseif ($balance < 0): ?>
                      <span class="text-success"><?= number_format(abs($balance)) ?> Over</span>
                      <?php else: ?>
                      <span class="text-primary">Cleared</span>
                      <?php endif; ?>
                    </td>
                    <td></td>
                  </tr>
                  <?php endforeach; ?>

                  <tr style="background:#e2e3e5; font-weight:bold; color:red" data-duplicate-group="<?= htmlspecialchars($name, ENT_QUOTES) ?>">
                    <td colspan="2">
                      Total (<?= $name ?>)
                      <?php
                        $sqlc = $db->conn->prepare("SELECT * FROM `customers_tbl` WHERE id = :id");
                        $sqlc->execute(['id' => $name]);
                        $customer = $sqlc->fetch(PDO::FETCH_ASSOC);
                        echo $customer ? ' - ' . htmlspecialchars($customer['fullname']) : '';
                      ?>
                    </td>
                    <td><?= $tAnimal ?></td>
                    <td></td>
                    <td></td>
                    <td><?= $tDeath ?></td>
                    <td><?= $tSurviving ?></td>
                    <td>₦<?= number_format($tExpected) ?></td>
                    <td>₦<?= number_format($tFirst) ?></td>
                    <td>₦<?= number_format($tSecond) ?></td>
                    <td>₦<?= number_format($tThird) ?></td>
                    <td>₦<?= number_format($tPaid) ?></td>
                    <td>
                      <?php if ($tBalance > 0): ?>
                      <span class="text-warning"><?= number_format($tBalance) ?> Remaining</span>
                      <?php elseif ($tBalance < 0): ?>
                      <span class="text-success"><?= number_format(abs($tBalance)) ?> Over</span>
                      <?php else: ?>
                      <span class="text-primary">Cleared</span>
                      <?php endif; ?>
                    </td>
                    <td></td>
                  </tr>

                  <tr>
                    <td colspan="14">&nbsp;</td>
                  </tr>

                  <?php endif; ?>
                  <?php endforeach; ?>
                </tfoot>
            </table>

            <?php
// Animal type names (loaded once)
$animalTypeMap = [];
foreach ($db->query("SELECT deptID, Department FROM `department_tbl`")->fetchAll(PDO::FETCH_ASSOC) as $d) {
    $animalTypeMap[$d['deptID']] = $d['Department'];
}

// Group records by Kudu market
$kuduGroups = [];
foreach ($records as $r) {
    if (empty($r['m3name'])) continue;
    $kuduGroups[$r['m3name']][] = $r;
}
ksort($kuduGroups);

function kuduBalanceCell($bal) {
    if ($bal > 0) return '<span class="text-warning">' . number_format($bal) . ' Remaining</span>';
    if ($bal < 0) return '<span class="text-success">' . number_format(abs($bal)) . ' Over</span>';
    return '<span class="text-primary">Cleared</span>';
}
?>

<div id="kuduGroups" class="mt-4 table-responsive">
  <table class="table table-bordered text-nowrap">
    <thead>
      <tr class="bg-primary text-black">
        <th colspan="14">
          LIST OF KUDU MARKET GROUPS
          <button type="button" class="btn btn-dark btn-sm no-print ml-2" onclick="printDiv('kuduGroups')">Print all Kudu</button>
        </th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($kuduGroups)): ?>
      <tr><td colspan="14" class="text-center">No Kudu market has been assigned yet.</td></tr>
      <?php endif; ?>

      <?php
        $g = ['animal'=>0,'death'=>0,'surv'=>0,'exp'=>0,'f'=>0,'s'=>0,'t'=>0,'paid'=>0,'bal'=>0];
        foreach ($kuduGroups as $kName => $rowsK):
          $s = ['animal'=>0,'death'=>0,'surv'=>0,'exp'=>0,'f'=>0,'s'=>0,'t'=>0,'paid'=>0,'bal'=>0];
          $kAttr = htmlspecialchars($kName, ENT_QUOTES);
      ?>
      <tr class="table-dark text-primary" data-kudu-group="<?= $kAttr ?>">
        <td colspan="14">
          <button type="button" class="btn btn-light btn-sm no-print kuduPrintBtn" data-kudu="<?= $kAttr ?>">Print</button>
          <strong>Kudu Market: <?= htmlspecialchars($kName) ?></strong>
        </td>
      </tr>
      <tr style="background:#f2f2f2; font-weight:bold;" data-kudu-group="<?= $kAttr ?>">
        <td>#</td>
        <td>Customer</td>
        <td>Total Animal</td>
        <td>Animal Type</td>
        <td>Death</td>
        <td>Surviving</td>
        <td>Expected Amount</td>
        <td>1st</td>
        <td>2nd</td>
        <td>3rd</td>
        <td>Total Paid</td>
        <td>Balance</td>
      </tr>

      <?php
        $n = 0;
        foreach ($rowsK as $r):
          $n++;
          $expected = (float)$r['animalPrice'] * (int)$r['surviving_animal'];
          $bal      = round($expected - (float)$r['total']);

          $s['animal'] += (int)$r['total_animal'];
          $s['death']  += (int)$r['death_animal'];
          $s['surv']   += (int)$r['surviving_animal'];
          $s['exp']    += $expected;
          $s['f']      += (float)$r['first_payment'];
          $s['s']      += (float)$r['second_payment'];
          $s['t']      += (float)$r['third_payment'];
          $s['paid']   += (float)$r['total'];
          $s['bal']    += $bal;
      ?>
      <tr data-kudu-group="<?= $kAttr ?>">
        <td><?= $n ?></td>
        <td><?= htmlspecialchars($r['customer_name'] ?? $r['fullname']) ?></td>
        <td><?= $r['total_animal'] ?></td>
        <td><?= htmlspecialchars($animalTypeMap[$r['animal_id']] ?? 'Unknown') ?></td>
        <td><?= $r['death_animal'] ?></td>
        <td><?= $r['surviving_animal'] ?></td>
        <td><?= number_format($expected) ?></td>
        <td><?= number_format($r['first_payment']) ?></td>
        <td><?= number_format($r['second_payment']) ?></td>
        <td><?= number_format($r['third_payment']) ?></td>
        <td><?= number_format($r['total']) ?></td>
        <td><?= kuduBalanceCell($bal) ?></td>
      </tr>
      <?php endforeach; ?>

      <tr style="background:#ffeeba; font-weight:bold;" data-kudu-group="<?= $kAttr ?>">
        <td colspan="2">Subtotal (<?= htmlspecialchars($kName) ?>)</td>
        <td><?= $s['animal'] ?></td>
        <td></td>
        <td><?= $s['death'] ?></td>
        <td><?= $s['surv'] ?></td>
        <td>₦<?= number_format($s['exp']) ?></td>
        <td>₦<?= number_format($s['f']) ?></td>
        <td>₦<?= number_format($s['s']) ?></td>
        <td>₦<?= number_format($s['t']) ?></td>
        <td>₦<?= number_format($s['paid']) ?></td>
        <td><?= kuduBalanceCell($s['bal']) ?></td>
      </tr>
      <tr><td colspan="12">&nbsp;</td></tr>

      <?php
          foreach ($g as $k => $v) { $g[$k] += $s[$k]; }
        endforeach;
      ?>
    </tbody>

    <?php if (!empty($kuduGroups)): ?>
    <tfoot>
      <tr style="background:#f1f1f1; font-weight:bold; color:red;">
        <td colspan="2">GRAND TOTAL (All Kudu Markets)</td>
        <td><?= $g['animal'] ?></td>
        <td></td>
        <td><?= $g['death'] ?></td>
        <td><?= $g['surv'] ?></td>
        <td>₦<?= number_format($g['exp']) ?></td>
        <td>₦<?= number_format($g['f']) ?></td>
        <td>₦<?= number_format($g['s']) ?></td>
        <td>₦<?= number_format($g['t']) ?></td>
        <td>₦<?= number_format($g['paid']) ?></td>
        <td><?= kuduBalanceCell($g['bal']) ?></td>
      </tr>
    </tfoot>
    <?php endif; ?>
  </table>
</div>


           

           
            </div>
            

            <div class="row">
              <div class="col-sm-6" id="expenses">
                <div class="table-responsive">
                  <table class="table table-bordered text-nowrap">
                    <thead>
                      <tr>
                        <th colspan="6">
                          <?php if ($_SESSION['role'] == 'Admin'): ?>
                          <button class="btn btn-primary" type="button" data-target="#modalUser" data-toggle="modal"><strong>Expenses</strong></button>
                          <?php endif ?>
                          <button class="btn btn-dark no-print" onclick="expenses('expenses')"><strong>Print</strong></button>
                          </th>
                      </tr>
                      <tr>
                        <th>#</th>
                        <th>Reason</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th class="no-print">Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                        $exponly = 0;
                        $exp = $db->conn->prepare("SELECT * FROM `expenses`
                        LEFT JOIN exp_list ON exp_list.id = expenses.reason
                        WHERE expenses.`status` = 'exp' AND driver_id = :id");
                        $exp->execute(['id' => $transport_id]);
                        $row_exps = $exp->fetchALL();
                        foreach ($row_exps as $index => $row_exp) :
                            $exponly  += $row_exp['amount']; 
                      ?>
                      <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= $row_exp['name'] ?></td>
                        <td class="text-danger"><?= number_format($row_exp['amount']) ?></td>
                        <td><?= $row_exp['daterecorded'] ?></td>
                        <td><?= $row_exp['timerecorded'] ?></td>
                        <td class="no-print">
                          <?php if ($_SESSION['role'] == 'Admin'): ?>
                          <a href="/delete-only-exp?id=<?= $row_exp['id'] ?>&tid=<?= $transport_id ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this record?')">Delete</a>
                          <button class="btn btn-info editExpenseBtn" data-toggle="modal" data-target="#modalUser" data-id="<?= $row_exp['id'] ?>" data-amount="<?= $row_exp['amount'] ?>" data-reason="<?= htmlspecialchars($row_exp['reason']) ?>">Edit</button>
                          <?php endif ?>
                        </td>
                      </tr>
                      <?php endforeach ?>
                    </tbody>
                    <tfoot>
                      <tr style="background:#f1f1f1; font-weight:bold; color:red">
                        <td colspan="2">Total</td>
                        <th colspan="4">₦<?= number_format($exponly) ?></th>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </div>

              <div class="col-sm-6" id="other_expenses">
                <div class="table-responsive">
                  <table class="table table-bordered text-nowrap">
                    <thead>
                      <?php if ($_SESSION['role'] == 'Admin'): ?>
                      <tr>
                        <th colspan="6">
                          <button type="button" data-target="#modelOtherExpenses" data-toggle="modal" class="btn btn-primary"><strong>Other Expenses</strong></button>
                          <button class="btn btn-dark no-print" onclick="other_expenses('other_expenses')"><strong>Print</strong></button>
                        </th>
                      </tr>
                      <?php endif ?>
                      <tr>
                        <th>#</th>
                        <th>Reason</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th class="no-print">Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                        $exponly = 0;
                        $exp = $db->conn->prepare("SELECT * FROM `expenses` 
                        LEFT JOIN exp_list ON exp_list.id = expenses.reason
                        WHERE expenses.`status` = 'other_exp' AND driver_id = :id");
                        $exp->execute(['id' => $transport_id]);
                        $row_exps = $exp->fetchALL();
                        foreach ($row_exps as $index => $row_exp) :
                            $exponly  += $row_exp['amount']; 
                      ?>
                      <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= $row_exp['name'] ?></td>
                        <td class="text-danger"><?= number_format($row_exp['amount']) ?></td>
                        <td><?= $row_exp['daterecorded'] ?></td>
                        <td><?= $row_exp['timerecorded'] ?></td>
                        <td class="no-print">
                          <?php if ($_SESSION['role'] == 'Admin'): ?>
                          <a href="/delete-other-expenses?id=<?= $row_exp['id'] ?>&tid=<?= $transport_id ?>" class="btn btn-sm btn-danger no-print" onclick="return confirm('Delete this record?')">Delete</a>
                          <button class="btn btn-info editOtherExpenseBtn" data-toggle="modal" data-target="#modelOtherExpenses" data-id="<?= $row_exp['id'] ?>" data-amount="<?= $row_exp['amount'] ?>" data-reason="<?= htmlspecialchars($row_exp['reason']) ?>">Edit</button>
                          <?php endif ?>
                        </td>
                      </tr>
                      <?php endforeach ?>
                    </tbody>
                    <tfoot>
                      <tr style="background:#f1f1f1; font-weight:bold; color:red">
                        <td colspan="2">Total</td>
                        <th colspan="4">₦<?= number_format($exponly) ?></th>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </div>
            </div>

            <div class="row">
              <?php if ($_SESSION['role'] == 'Admin' || $_SESSION['role'] == 'Agent'): ?>
              <div class="col-sm-6" id="comments">
                <div class="table-responsive">
                  <table class="table table-bordered text-nowrap">
                    <thead>
                      <tr>
                        <th colspan="6">
                          <button type="button" data-target="#modelComment" data-toggle="modal" class="btn btn-primary"><strong>Comments</strong></button>
                          <button class="btn btn-dark no-print" onclick="comments('comments')"><strong>Print</strong></button>
                        </th>
                      </tr>
                      <tr>
                        <th>#</th>
                        <th>Comment</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th class="no-print">Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                        $comment = $db->conn->prepare("SELECT * FROM `expenses` WHERE `status` = 'comment' AND driver_id = :id");
                        $comment->execute(['id' => $transport_id]);
                        $row_comments = $comment->fetchALL();
                        $totalAmountForComment = 0;
                        foreach ($row_comments as $index => $row_comment) :
                            $totalAmountForComment += $row_comment['amount']; 
                      ?>
                      <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= $row_comment['reason'] ?></td>
                        <td class="text-danger"><?= number_format($row_comment['amount']) ?></td>
                        <td><?= date('d M Y', strtotime($row_comment['daterecorded'])) ?></td>
                        <td><?= date('h:i A', strtotime($row_comment['timerecorded'])) ?></td>
                        <td class="no-print">
                          <a href="/delete-comment?id=<?= $row_comment['id'] ?>&tid=<?= $transport_id ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this record?')">Delete</a>
                          <button class="btn btn-info btn-edit-comment" data-id="<?= $row_comment['id'] ?>" data-comment="<?= htmlspecialchars($row_comment['reason']) ?>" data-amount="<?= $row_comment['amount'] ?>">Edit</button>
                        </td>
                      </tr>
                      <?php endforeach ?>
                      <tfoot>
                        <tr style="background:#f1f1f1; font-weight:bold; color:red">
                          <td colspan="2">Total</td>
                          <td colspan="4">₦<?= number_format($totalAmountForComment) ?></td>
                        </tr>
                      </tfoot>
                    </tbody>
                  </table>
                </div>
              </div>
              <?php endif ?>

              <div class="col-sm-6" id="other_comments">
                <div class="table-responsive">
                  <table class="table table-bordered text-nowrap">
                    <thead>
                      <tr>
                        <th colspan="5">
                          <?php if ($_SESSION['role'] == 'Admin'): ?>
                          <button type="button" data-target="#modelotherComment" data-toggle="modal" class="btn btn-primary"><strong>Other Comments</strong></button>
                          <?php endif ?>
                          <button class="btn btn-dark no-print" onclick="other_comments('other_comments')"><strong>Print</strong></button>
                        </th>
                      </tr>
                      <tr>
                        <th>#</th>
                        <th>Other Comment</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th class="no-print">Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                        $comment = $db->conn->prepare("SELECT * FROM `expenses` WHERE `status` = 'other_comment' AND driver_id = :id");
                        $comment->execute(['id' => $transport_id]);
                        $row_comments = $comment->fetchALL();
                        foreach ($row_comments as $index => $row_comment) : 
                      ?>
                      <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= $row_comment['reason'] ?></td>
                        <td><?= date('d M Y', strtotime($row_comment['daterecorded'])) ?></td>
                        <td><?= date('h:i A', strtotime($row_comment['timerecorded'])) ?></td>
                        <td class="no-print">
                          <?php if ($_SESSION['role'] == 'Admin'): ?>
                          <a href="/delete-comment?id=<?= $row_comment['id'] ?>&tid=<?= $transport_id ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this record?')">Delete</a>
                          <button class="btn btn-info btn-edit-othercomment" data-id="<?= $row_comment['id'] ?>" data-comment="<?= htmlspecialchars($row_comment['reason']) ?>">Edit</button>
                          <?php endif ?>
                        </td>
                      </tr>
                      <?php endforeach ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <?php if ($_SESSION['role'] == 'Admin'): ?>
            <div class="row">
              <div class="col-sm-12" id="diary">
                <div class="table table-responsive">
                  <table class="table table-bordered text-nowrap">
                    <thead>
                      <tr>
                        <th colspan="5">
                          <button type="button" data-target="#modeldiary" data-toggle="modal" class="btn btn-primary"><strong>Diary</strong></button>
                          <button class="btn btn-dark no-print" onclick="diary('diary')"><strong>Print</strong></button>
                        </th>
                      </tr>
                      <tr>
                        <th>#</th>
                        <th>Diary Note</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                        $diary = $db->conn->prepare("SELECT * FROM `expenses` WHERE `status` = 'diary' AND driver_id = :id");
                        $diary->execute(['id' => $transport_id]);
                        $row_diarys = $diary->fetchALL();
                        foreach ($row_diarys as $index => $row_diary) : 
                      ?>
                      <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= $row_diary['reason'] ?></td>
                        <td><?= $row_diary['daterecorded'] ?></td>
                        <td><?= $row_diary['timerecorded'] ?></td>
                        <td class="no-print">
                          <a href="/delete-other-expenses?id=<?= $row_diary['id'] ?>&tid=<?= $transport_id ?>" class="btn btn-sm btn-danger no-print" onclick="return confirm('Delete this record?')">Delete</a>
                          <button class="btn btn-info btn-edit-diary" data-id="<?= $row_diary['id'] ?>" data-comment="<?= htmlspecialchars($row_diary['reason']) ?>">Edit</button>
                        </td>
                      </tr>
                      <?php endforeach ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
            <?php endif ?>

          </div>
        </div>
      </div>
    </div>
    </div>
</div>

    <div class="modal fade" id="receiptModal" tabindex="-1">
      <div class="modal-dialog">
        <div class="modal-content">

          <div class="modal-header">
            <h5 class="modal-title">Payment Receipt</h5>
            <button type="button" class="close text-danger" data-dismiss="modal"><span>&times;</span></button>
          </div>

          <div class="modal-body" id="receiptContent">
            Loading...
          </div>

          <div class="modal-footer">
            <button onclick="printReceipt()" class="btn btn-primary">Print and share receipt</button>
          </div>
        </div>
      </div>
    </div>

<!-- Quick add customer modal -->
    <div class="modal fade" id="quickCustomerModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title text-primary"><strong>Add New Customer</strong></h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true" class="text-danger"><strong>&times;</strong></span>
            </button>
          </div>
          <div class="modal-body">
            <form id="quickCustomerForm">
              <div class="form-group">
                <label>Fullname</label>
                <input type="text" id="qc_name" name="fname" class="form-control" required>
              </div>
              <div class="form-group">
                <label>Phone</label>
                <input type="number" id="qc_phone" name="phone" class="form-control">
                <small class="text-danger" id="qc_errorPhone"></small>
              </div>
              <div class="form-group">
                <label>Address</label>
                <textarea id="qc_address" name="address" class="form-control"></textarea>
              </div>
              <button type="submit" class="btn btn-primary" id="qc_saveBtn"><strong>Save &amp; Select</strong></button>
            </form>
          </div>
        </div>
      </div>
    </div>

<!-- mpdal -->
    <div class="modal fade" id="modeldiary" tabindex="-1">
      <div class="modal-dialog">
        <div class="modal-content">

          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title">
              <i class="fas fa-comment"></i> Add Diary
            </h5>
            <button type="button" class="close text-white" data-dismiss="modal">
              <span>&times;</span>
            </button>
          </div>

          <div class="modal-body">
            <form id="diarForm">
              <input type="hidden" name="id" id="diary_id">
              <input type="text" name="fstatus" id="fstatus" value="transp" hidden>
              
              <div class="form-group">
                <label><strong>Diary</strong></label>
                <textarea id="diary_text" name="comment" class="form-control" rows="4" required></textarea>
                <small class="text-danger" id="errorComment"></small>
              </div>

              <input type="hidden" name="transport_id" value="<?= $transport_id ?? '' ?>">

              <div class="modal-footer p-0 pt-3">
                <button type="submit" class="btn btn-primary">
                  <i class="fas fa-save"></i> Save Diary
                </button>
                
              </div>

            </form>
          </div>

        </div>
      </div>
    </div>

    <div class="modal fade" id="modelotherComment" tabindex="-1">
      <div class="modal-dialog">
        <div class="modal-content">

          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title">
              <i class="fas fa-comment"></i> Add Other Comment
            </h5>
            <button type="button" class="close text-white" data-dismiss="modal">
              <span>&times;</span>
            </button>
          </div>

          <div class="modal-body">
            <form id="othercommentForm">
              <input type="text" name="fstatus" id="fstatus" value="transp" hidden>
              <input type="hidden" name="id" id="othercomment_id">

              <div class="form-group">
                <label><strong>Other Comment</strong></label>
                <textarea name="comment" id="othercomment_text" class="form-control" rows="4" required></textarea>
                <small class="text-danger" id="errorComment"></small>
              </div>

              <input type="hidden" name="transport_id" value="<?= $transport_id ?? '' ?>">

              <div class="modal-footer p-0 pt-3">
                <button type="submit" class="btn btn-primary" id="othercomment-btn" data-mode="add">
                  <i class="fas fa-save"></i> Save Comment
                </button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                  Close
                </button>
              </div>

            </form>
          </div>

        </div>
      </div>
    </div>

    <div class="modal fade" id="modelComment" tabindex="-1">
      <div class="modal-dialog">
        <div class="modal-content">

          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title">
              <i class="fas fa-comment"></i> Add Comment
            </h5>
            <button type="button" class="close text-white" data-dismiss="modal">
              <span>&times;</span>
            </button>
          </div>

          <div class="modal-body">
            <form id="commentForm">
              <input type="text" name="id" id="comment_id" hidden>
              <input type="text" name="fstatus" id="fstatus" value="transp" hidden>
              
              <div class="form-group">
                <label><strong>Amount</strong></label>
                <input type="number" id="commentAmount" name="amount" class="form-control" required>
              </div>
              <div class="form-group">
                <label><strong>Comment</strong></label>
                <textarea name="comment" id="comment_text" class="form-control" required></textarea>
                <small class="text-danger" id="errorComment"></small>
              </div>

              <input type="hidden" name="transport_id" value="<?= $transport_id ?? '' ?>">

              <div class="modal-footer p-0 pt-3">
                <button type="submit" class="btn btn-primary" id="comment-btn" data-mode="add">
                  <i class="fas fa-save"></i> Save Comment
                </button>
               
              </div>

            </form>
          </div>

        </div>
      </div>
    </div>

    <div class="modal fade" id="modalUser" tabindex="-1" role="dialog" aria-labelledby="modelTitleId"
      aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title text-primary"><strong>Expenses Window</strong></h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true" class="text-danger"><strong>&times;</strong></span>
            </button>
          </div>
          <div class="modal-body">
            <form id="userForm">
              <input type="text" name="id" id="edit_id" hidden>
              <input type="text" name="userID" id="userID" value="<?= $transport_id ?>" hidden>
              <input type="text" name="agent_id" id="" value="8080" hidden>
              <input type="text" name="fstatus" id="fstatus" value="transp" hidden>

              <div class="form-group">
                <label for="my-input">Amount</label>
                <input id="Amount" class="form-control" type="number" name="amount">
                <small class="text-danger" id="errorAmount"></small>
              </div>

              <div class="form-group">
                <label for="my-input">Reason</label>
                 <select name="reason" id="reason" class="form-control" required>
                  <option value="">--Select Reason--</option>
                  <?php
                    $stmt = $db->conn->prepare('SELECT * FROM exp_list WHERE `status` = \'active\' ORDER BY name ASC');
                    $stmt->execute();
                    $row_expList = $stmt->fetchALL();
                    foreach($row_expList AS $rowExp): ?>
                    <option value="<?= $rowExp['id'] ?>"><?= $rowExp['name'] ?></option>
                  <?php endforeach ?>
                </select>
                <small class="text-danger" id="errorReason"></small>
              </div>
              <button type="submit" class="btn btn-primary" id="action-btn"
                data-mode='add'><strong>Save</strong></button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <div class="modal fade" id="modelOtherExpenses" tabindex="-1" role="dialog" aria-labelledby="modelTitleId"
      aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title text-primary"><strong>Other Expenses</strong></h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true" class="text-danger">&times;</span>
            </button>
          </div>
          <div class="modal-body">
              
            <form id="formUnit">
              <input type="text" name="id" id="other_edit_id" hidden>
              <input type="text" name="userID" id="userID" value="<?= $transport_id ?>" hidden>
              <input type="text" name="agent_id" id="" hidden>
              <input type="text" name="fstatus" id="fstatus" value="transp" hidden>

              <input type="hidden" name="mode" id="other_mode" value="add">

              <div class="form-group">
                <label for="my-input">Amount</label>
                <input id="other_amount_field" class="form-control" type="number" name="amount" required>
                <small class="text-danger" id="errorAmount"></small>
              </div>
              <input type="hidden" name="transport_id" value="<?= $transport_id ?? '' ?>">
              <div class="form-group">
                <label for="my-input">Reason</label>
                <select name="reason" id="reason" class="form-control" required>
                  <option value="">--Select Reason--</option>
                  <?php
                    $stmt = $db->conn->prepare('SELECT * FROM exp_list WHERE `status` = \'active\' ORDER BY name ASC');
                    $stmt->execute();
                    $row_expList = $stmt->fetchALL();
                    foreach($row_expList AS $rowExp): ?>
                    <option value="<?= $rowExp['id'] ?>"><?= $rowExp['name'] ?></option>
                  <?php endforeach ?>
                </select>

                <small class="text-danger" id="errorReason"></small>
              </div>
              
              <button type="submit" class="btn btn-primary" id="other-action-btn" data-mode='add'><strong>Save</strong></button>
            </form>
          </div>
        </div>
      </div>
    </div>

<?php require 'partials/footer.php'; ?>

<script>
  function initSelect2(selector) {
      $(selector).select2({
          placeholder: "--select--",
          allowClear: true,
          width: '100%'
      });
    }
    initSelect2('.market-select, .select-market');
    initSelect2('.market-select, .select-customers');
</script>

<!-- model receipt -->
<script>
	    let currentId = '';
	    let currentPhone = '';
	    let currentTid = '';

	    document.querySelectorAll('.receiptBtn').forEach(btn => {
	      btn.addEventListener('click', function() {

	        currentId = this.dataset.id;
	        currentPhone = this.dataset.phone;
	        currentTid = this.dataset.tid;

	        // Show phone in modal
	        document.getElementById('phoneLabel').innerText = currentPhone;

	        // Load receipt content via AJAX
	        fetch('/receipt?id=' + currentId + '&tid=' + currentTid)
	          .then(res => res.text())
	          .then(data => {
	            document.getElementById('receiptContent').innerHTML = data;
	          });
	      });
	    });

      document.querySelectorAll('.receiptBtn').forEach(button => {
	      button.addEventListener('click', function() {
	        let id = this.dataset.id;
	        let tid = this.dataset.tid;

	        fetch(`/receipt-modal?id=${id}&tid=${tid}`)
	          .then(response => response.text())
	          .then(data => {
	            document.getElementById('receiptContent').innerHTML = data;
	            let modal = new bootstrap.Modal(document.getElementById('receiptModal'));
	            modal.show();
	          });
	      });
	    });
      function printReceipt() {
	      let content = document.getElementById('receiptPrintArea').innerHTML;

	      let win = window.open('', '', 'width=700,height=700');
	      win.document.write(`
	            <html>
	            <head>
	                <title>Receipt</title>
	                <style>
	                    body { font-family: Arial; padding:20px; }
	                    table { width:100%; border-collapse: collapse; }
	                    th, td { border:1px solid #000; padding:6px; }
	                </style>
	            </head>
	            <body onload="window.print();window.close();">
	                ${content}
	            </body>
	            </html>
	            `);
	      win.document.close();
	    }

      function shareOnWhatsApp(id, tid, phone, customerName, key) {
          if (!phone || phone.trim() === "") {
              alert("Customer phone number is missing.");
              return;
          }

          // Clean up the phone number for international format (e.g., Nigeria +234)
          let formattedPhone = phone.trim();
          if (formattedPhone.startsWith('0')) {
              formattedPhone = '234' + formattedPhone.substring(1);
          }

          let name = customerName ? customerName : "Valued Customer";

          // Generate a direct URL link to your existing receipt controller route
          let receiptLink = window.location.origin + `/receipt?id=${id}&tid=${tid}&k=${key}&format=pdf`;

          // Craft a clean, professional message
          let message = `Hello *${name}*,\n\nYour transportation and payment receipt from *Bashir Madaki Transport* is ready.\n\n📄 View or download your receipt here:\n${receiptLink}\n\nThank you for your patronage!`;
          
          let whatsappUrl = `https://wa.me/${formattedPhone}?text=${encodeURIComponent(message)}`;
          window.open(whatsappUrl, '_blank');
      }

      function sendAllReceiptsViaAPI(transportId) {
          const post = (extra) => {
              const fd = new FormData();
              fd.append('transport_id', transportId);
              Object.keys(extra || {}).forEach(k => fd.append(k, extra[k]));
              return fetch('/send-bulk-whatsapp', { method: 'POST', body: fd }).then(r => r.json());
          };
          const esc = (t) => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));

          Swal.fire({ title: 'Checking customers...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

          // Step 1: preview who can receive a receipt (nothing is sent yet)
          post({ dry: 1 }).then(pre => {
              if (!pre.status) { Swal.fire({ icon: 'error', title: 'Failed', text: pre.message }); return; }
              if (pre.results.filter(x => x.status === 'ready').length === 0) {
                  Swal.fire({ icon: 'warning', title: 'No phone numbers', text: 'None of the customers on this motor have a valid phone number. Add numbers in Manage Customers first.' });
                  return;
              }
              const missing = pre.results.filter(x => x.status === 'skipped').map(x => esc(x.name)).join(', ');
              Swal.fire({
                  icon: 'question',
                  title: 'Send receipts on WhatsApp?',
                  html: '<b>' + esc(pre.message) + '</b>' + (missing ? '<div style="margin-top:10px;font-size:12px;color:#666;text-align:left">Will be skipped: ' + missing + '</div>' : ''),
                  showCancelButton: true,
                  confirmButtonText: 'Send now'
              }).then(c => {
                  if (!c.isConfirmed) return;
                  Swal.fire({ title: 'Sending receipts...', text: 'Please keep this page open. This can take a minute.', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                  // Step 2: send
                  post({}).then(showResult).catch(netError);
              });
          }).catch(netError);

          function showResult(data) {
              if (!data.status) { Swal.fire({ icon: 'error', title: 'Failed', text: data.message }); return; }
              const rows = data.results.map(x => {
                  const colour = x.status === 'sent' ? '#0f7b4b' : (x.status === 'failed' ? '#c0392b' : '#b45309');
                  const link = x.wa_link ? ' <a href="' + esc(x.wa_link) + '" target="wa_manual">send manually</a>' : '';
                  return '<tr><td>' + esc(x.name) + '</td><td style="color:' + colour + ';font-weight:600">' + esc(x.status) + '</td><td style="font-size:11px">' + esc(x.detail) + link + '</td></tr>';
              }).join('');
              Swal.fire({
                  icon: data.failed ? 'warning' : 'success',
                  title: data.message,
                  width: 720,
                  html: '<div style="max-height:320px;overflow:auto;text-align:left"><table class="table table-sm"><thead><tr><th>Customer</th><th>Result</th><th>Note</th></tr></thead><tbody>' + rows + '</tbody></table></div>'
              });
          }
          function netError(err) {
              console.error(err);
              Swal.fire({ icon: 'error', title: 'Error', text: 'A network or server error occurred. Check the receipts already sent before trying again.' });
          }
      }
      //////end

</script>
<!-- model receipt -->


<script>
    $(document).ready(function() {
      
      // Function to completely clear validation messages and reset form
      function resetDiaryForm() {
          $('#diarForm')[0].reset();
          $('#diary_id').val('');
          $('#errorComment').text('');
          
          // Reset save button back to defaults
          $('#diary-btn')
              .text('Save Diary')
              .removeClass('btn-info')
              .addClass('btn-success')
              .data('mode', 'add');
              
          $('.modal-title').html('<i class="fas fa-comment"></i> Add Diary');
      }

      // Reset when modal gets closed
      $('#modeldiary').on('hidden.bs.modal', function () {
          resetDiaryForm();
      });

      // Form Submission (Handles both Add & Edit)
      $('#diarForm').on('submit', function(e) {
          e.preventDefault();
          
          // Clear previous error messages
          $('#errorComment').text('');

          // Get current mode from the button data attribute
          let currentMode = $('#diary-btn').data('mode') || 'add';
          
          // Serialize form values and append the current operation mode
          let formData = $(this).serialize() + '&mode=' + currentMode;

          $.ajax({
              url: 'model/add_diary.php', 
              type: 'POST',
              dataType: 'JSON',
              data: formData,
              success: function(response) {
                  if (response.status) {
                      const Toast = Swal.mixin({
                          toast: true,
                          position: "top-end",
                          showConfirmButton: false,
                          timer: 2000
                      });

                      Toast.fire({
                          icon: "success",
                          title: response.success.message
                      }).then(() => {
                          location.reload(); // Reload page to view updates
                      });

                      $('#modeldiary').modal('hide');
                      resetDiaryForm();
                  } else {
                      // Validation errors returned from PHP handler
                      if (response.errors.comment) {
                          $('#errorComment').text(response.errors.comment);
                      }
                      if (response.errors.general) {
                          alert(response.errors.general);
                      }
                  }
              },
              error: function(xhr, status, error) {
                  console.error("XHR response: ", xhr.responseText);
                  alert('An error occurred while saving the diary: ' + error);
              }
          });
      });

      $(document).on('click', '.edit-diary-btn', function() {
          let diaryId = $(this).data('id');
          let diaryText = $(this).data('reason');

          // Fill inputs
          $('#diary_id').val(diaryId);
          $('#diary_text').val(diaryText);

          // Transform modal headers & save buttons to edit configuration
          $('.modal-title').html('<i class="fas fa-edit"></i> Edit Diary');
          $('#diary-btn')
              .text('Update Diary')
              .removeClass('btn-success')
              .addClass('btn-info')
              .data('mode', 'edit');

          // Open the modal
          $('#modeldiary').modal('show');
      });
  });
</script>

<script type="text/javascript">
  $(document).ready(function() {
      let rowCount = 1;

      // Fill the price box when an animal is chosen (works for rows added later too)
      $(document).on('change', '.animal-select', function () {
        const price = $(this).find('option:selected').data('price');
        $(this).closest('td').find('.animal-text').val(price !== undefined ? price : '');
      });
      
      // Dynamic "Add Person" rows
      $('#addRow').click(function() {
          rowCount++;
          
          let $newRow = $(`
          <tr>
              <td>${rowCount}</td>
              
              <td> <select name="fullname[]" class="form-control select-customers" required <?= $ro ?> >
                <option value="">--select--</option>
                <?php
                $stmtc = $db->query("SELECT * FROM `customers_tbl` WHERE `status` = 'active' ORDER BY `fullname` ");
                $rowCs = $stmtc->fetchAll();
                foreach($rowCs as $rowC) : ?>
                  <option value="<?= $rowC['id'] ?>">
                    <?= htmlspecialchars($rowC['fullname']) ?>
                  </option>
                <?php endforeach ?>
              </select>
              <?php if ($_SESSION['role'] == 'Admin'): ?>
              <button type="button" class="btn btn-sm btn-outline-success mt-1 quickAddCustomerBtn">+ New customer</button>
              <?php endif ?>
              </td>
              <td>
                  <select name="market[]" class="form-control select-market" required>
                    <option value="">--select--</option>
                    <?php foreach ($markets2 as $market2): ?>
                    <option value="<?= $market2['id'] ?>"><?= htmlspecialchars($market2['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
              </td>

              <td>
                <select name="market_kudu[]" class="form-control select-market">
                  <option value="">--select--</option>
                  <?php foreach ($markets3 as $m): ?>
                  <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>

              <td>
                  <select name="animal[]" class="form-control animal-select w-100"><?= $animalOptions ?></select>
                  <input type="text" name="animal_tp_cost[]" class="form-control animal-text w-100 mt-1" placeholder="Price (₦)" readonly>
              </td>
              <td><input type="number" name="total_animal[]" style="width: 66px;" class="form-control"></td>
              <td><input type="number" name="death_animal[]" style="width: 66px;" class="form-control"></td>
              <td><input type="number" name="surviving_animal[]" style="width: 66px;" class="form-control"></td>
              <td><input type="number" name="first_payment[]" style="width: 85px;" class="form-control"></td>
              <td><input type="number" name="second_payment[]" style="width: 85px;" class="form-control"></td>
              <td><input type="number" name="third_payment[]" style="width: 85px;" class="form-control"></td>
              <td><input type="number" name="total[]" style="width: 86px;" class="form-control"></td>
              <td><button style="width: 32px;" type="button" class="btn btn-danger removeRow">X</button></td>
          </tr>`);
          
          $('#tableBody').append($newRow);
          
          initSelect2($newRow.find('.select-market')); 
          initSelect2($newRow.find('.select-customers')); 

      });

      $(document).on('click', '.removeRow', function() {
          if ($('#tableBody tr').length > 1) {
              $(this).closest('tr').remove();
          } else {
              alert("At least one row must remain.");
          }
      });
  });

  // 🔸 HANDLE PRINTING FOR UNIQUE DUPLICATE NAMES
  function printDuplicateSection(customerName) {
      let headerRow = document.querySelector("#printGroupMarket thead") || document.querySelector("table thead");
      let tableHeader = headerRow ? headerRow.innerHTML : "";
      
      let rowsHtml = "";
      let matchingRows = document.querySelectorAll(`tr[data-duplicate-group="${customerName}"]`);
      
      matchingRows.forEach(row => {
          rowsHtml += row.outerHTML;
      });

      if (!rowsHtml) {
          alert("Could not extract printable data matching: " + customerName);
          return;
      }

      let headArea = document.getElementById("headArea") ? document.getElementById("headArea").innerHTML : "";

      let fullContent = `
          <div class="print-header">
             <center><h1>BASHIR MADAKI TRANSPORTATION  RECEIPT</h1></center>
              <h3>Group: ${customerName}</h3>
              <table>
                <tr>
                    <th>Driver</th>
                    <th>Yan Waju</th>
                    <th>Motor No</th>
                    <th>Date</th>
                </tr>
                <tr>
                    <td><?= !empty($driverInfo['driver_name']) ? $driverInfo['driver_name'] : '' ?></td>
                    <td><?= !empty($driverInfo['yan_waju']) ? $driverInfo['yan_waju'] : '' ?></td>
                    <td><?= !empty($driverInfo['bossno']) ? $driverInfo['bossno'] : '' ?></td>
                    <td><?= !empty($driverInfo['deliverydate']) ? $driverInfo['deliverydate'] : '' ?></td>
                </tr>
              </table>
          </div>
          <table>
              <thead>
                  ${tableHeader}
              </thead>
              <tbody>
                  ${rowsHtml}
              </tbody>
          </table>
      `;

      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
          <!DOCTYPE html>
          <html>
          <head>
              <title>Duplicate Group Ledger - ${customerName}</title>
              <style>
                  @page { size: A4; margin: 10mm; }

                  body {
                      font-family: Arial, sans-serif;
                      font-size: 14px;
                      padding: 10px;
                  }

                  table {
                      width: 100%;
                      border-collapse: collapse;
                      margin-bottom: 10px;
                  }

                  th, td {
                      border: 1px solid #000;
                      padding: 5px;
                      text-align: left;
                  }

                  th {
                      background: #f2f2f2;
                  }

                  .print-header {
                      margin-bottom: 10px;
                  }

                  .print-header h3 {
                      margin: 10px 0 0 0;
                      font-size: 18px;
                  }

                  .no-print { display:none; }
                  .overpaid { background:#f8d7da; }
                  .table-success { background:#d4edda; }
              </style>
          </head>
          <body>
              ${fullContent}
          </body>
          </html>
      `);

      win.document.close();
      win.focus();
      win.print();
  }

  // 🔸 HANDLE PRINTING FOR MARKET GROUPS
  function printMarketSection(marketName) {
      let headerRow = document.querySelector("#printGroupMarket thead") || document.querySelector("table thead");
      let tableHeader = headerRow ? headerRow.innerHTML : "";
      
      let rowsHtml = "";
      let matchingRows = document.querySelectorAll(`tr[data-market-group="${marketName}"]`);
      
      matchingRows.forEach(row => {
          rowsHtml += row.outerHTML;
      });

      if (!rowsHtml) {
          alert("Could not extract printable data for market: " + marketName);
          return;
      }

      let headArea = document.getElementById("headArea") ? document.getElementById("headArea").innerHTML : "";

      let fullContent = `
          <div class="print-header">
              ${headArea}
              <h3>Market: ${marketName}</h3>
          </div>
          <table>
              <thead>
                  ${tableHeader}
              </thead>
              <tbody>
                  ${rowsHtml}
              </tbody>
          </table>
      `;

      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
          <!DOCTYPE html>
          <html>
          <head>
              <title>Market Summary Report - ${marketName}</title>
              <style>
                  @page { size: A4; margin: 10mm; }

                  body {
                      font-family: Arial, sans-serif;
                      font-size: 14px;
                      padding: 10px;
                  }

                  table {
                      width: 100%;
                      border-collapse: collapse;
                      margin-bottom: 10px;
                  }

                  th, td {
                      border: 1px solid #000;
                      padding: 5px;
                      text-align: left;
                  }

                  th {
                      background: #f2f2f2;
                  }

                  .print-header {
                      margin-bottom: 10px;
                  }

                  .print-header h3 {
                      margin: 10px 0 0 0;
                      font-size: 18px;
                  }

                  .no-print { display:none; }
                  .overpaid { background:#f8d7da; }
                  .table-success { background:#d4edda; }
              </style>
          </head>
          <body>
              ${fullContent}
          </body>
          </html>
      `);

      win.document.close();
      win.focus();
      win.print();
  }

  // Helper window layout function
  function openPrintWindow(title, headArea, labelText, tableHeader, rowsHtml) {
      let printWindow = window.open('', '', 'height=750,width=1050');
      printWindow.document.write('<html><head><title>' + title + '</title>');
      
      document.querySelectorAll('link[rel="stylesheet"]').forEach(link => {
          printWindow.document.write('<link rel="stylesheet" href="' + link.href + '">');
      });
      
      printWindow.document.write('<style>@media print { .no-print { display: none !important; } } body { padding: 30px; }</style>');
      printWindow.document.write('</head><body>');
      printWindow.document.write(headArea); 
      printWindow.document.write('<br><h4 class="text-center" style="margin: 20px 0;">Summary Statement: <b>' + labelText + '</b></h4>');
      printWindow.document.write('<table class="table table-bordered text-nowrap"><thead>' + tableHeader + '</thead><tbody>' + rowsHtml + '</tbody></table>');
      printWindow.document.write('</body></html>');
      printWindow.document.close();
      
      printWindow.onload = function() {
          printWindow.focus();
          printWindow.print();
          printWindow.close();
      };
  }

  // Existing fallback global triggers
  function printDiv(divName) {
      var content = document.getElementById(divName) ? document.getElementById(divName).innerHTML : "";
      
      if (!content) {
          alert("Could not find the printable section: " + divName);
          return;
      }

      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
          <!DOCTYPE html>
          <html>
          <head>
              <title>Print All Documents</title>
              <style>
                  @page { size: A4; margin: 10mm; }

                  body {
                      font-family: Arial, sans-serif;
                      font-size: 14px;
                      padding: 10px;
                  }

                  table {
                      width: 100%;
                      border-collapse: collapse;
                      margin-bottom: 10px;
                  }

                  th, td {
                      border: 1px solid #000;
                      padding: 5px;
                      text-align: left;
                  }

                  th {
                      background: #f2f2f2;
                  }

                  .print-header {
                      margin-bottom: 10px;
                  }

                  .print-header h3 {
                      margin: 0;
                      font-size: 18px;
                  }

                  .no-print { display:none; }
                  .overpaid { background:#f8d7da; }
                  .table-success { background:#d4edda; }
              </style>
          </head>
          <body>
              ${content}
          </body>
          </html>
      `);

      win.document.close();
      win.focus();
      win.print();
  }

  function printHead(divName) {
      var content = document.getElementById(divName) ? document.getElementById(divName).innerHTML : "";
      
      if (!content) {
          alert("Could not find the printable section: " + divName);
          return;
      }

      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
          <!DOCTYPE html>
          <html>
          <head>
              <title>Print Document</title>
              <style>
                  @page { size: A4; margin: 10mm; }

                  body {
                      font-family: Arial, sans-serif;
                      font-size: 14px;
                      padding: 10px;
                  }

                  table {
                      width: 100%;
                      border-collapse: collapse;
                      margin-bottom: 10px;
                  }

                  th, td {
                      border: 1px solid #000;
                      padding: 5px;
                      text-align: left;
                  }

                  th {
                      background: #f2f2f2;
                  }

                  .print-header {
                      margin-bottom: 10px;
                  }

                  .print-header h3 {
                      margin: 0;
                      font-size: 18px;
                  }

                  .no-print { display:none; }
                  .overpaid { background:#f8d7da; }
                  .table-success { background:#d4edda; }
              </style>
          </head>
          <body>
              ${content}
          </body>
          </html>
      `);

      win.document.close();
      win.focus();
      win.print();
  }

  // Back-end binding modals handlers
  $(document).on('click', '.btn-edit-comment', function() {
    let id = $(this).data('id');
    let comment = $(this).data('comment');
    let commentAmount = $(this).data('amount');

    $('#comment_id').val(id);
    $('#comment_text').val(comment);
    $('#commentAmount').val(commentAmount);

    $('#comment-btn').text('Update Comment').removeClass('btn-success').addClass('btn-info').data('mode', 'edit');
    $('#modelComment').modal('show');
  });

  $(document).on('click', '.btn-edit-othercomment', function() {
    let id = $(this).data('id');
    let comment = $(this).data('comment');

    $('#othercomment_id').val(id);
    $('#othercomment_text').val(comment);

    $('#othercomment-btn').text('Update Comment').removeClass('btn-success').addClass('btn-info').data('mode', 'edit');
    $('#modelotherComment').modal('show');
  });

  $(document).on('click', '.btn-edit-diary', function() {
    let id = $(this).data('id');
    let comment = $(this).data('comment');

    $('#diary_id').val(id);
    $('#diary_text').val(comment);

    $('#diary-btn').text('Update Diary').removeClass('btn-success').addClass('btn-info').data('mode', 'edit');
    $('#modeldiary').modal('show');
  });
</script>

<script>
    function expenses() {
      var content = document.getElementById('expenses').innerHTML;
      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
                <html>
                <head>
                    <title><?= $driverInfo['driver_name'] ?>>Transportation Record</title>
                    <style>
                        @page { size: A4; margin: 10mm; }

                        body {
                            font-family: Arial, sans-serif;
                            font-size: 14px;
                            padding: 10px;
                        }

                        table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 10px;
                        }

                        th, td {
                            border: 1px solid #000;
                            padding: 5px;
                            text-align: left;
                        }

                        th {
                            background: #f2f2f2;
                        }

                        .print-header {
                            margin-bottom: 10px;
                        }

                        .print-header h3 {
                            margin: 0;
                            font-size: 18px;
                        }

                        .no-print { display:none; }
                        .overpaid { background:#f8d7da; }
                        .table-success { background:#d4edda; }
                    </style>
                </head>
                <body>
                    ${content}
                </body>
                </html>
            `);

      win.document.close();
      win.focus();
      win.print();
    }

    function other_expenses() {
      var content = document.getElementById('other_expenses').innerHTML;
      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
                <html>
                <head>
                    <title><?= $driverInfo['driver_name'] ?>>Transportation Record</title>
                    <style>
                        @page { size: A4; margin: 10mm; }

                        body {
                            font-family: Arial, sans-serif;
                            font-size: 14px;
                            padding: 10px;
                        }

                        table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 10px;
                        }

                        th, td {
                            border: 1px solid #000;
                            padding: 5px;
                            text-align: left;
                        }

                        th {
                            background: #f2f2f2;
                        }

                        .print-header {
                            margin-bottom: 10px;
                        }

                        .print-header h3 {
                            margin: 0;
                            font-size: 18px;
                        }

                        .no-print { display:none; }
                        .overpaid { background:#f8d7da; }
                        .table-success { background:#d4edda; }
                    </style>
                </head>
                <body>
                    ${content}
                </body>
                </html>
            `);

      win.document.close();
      win.focus();
      win.print();
    }

    function comments() {
      var content = document.getElementById('comments').innerHTML;
      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
                <html>
                <head>
                    <title><?= $driverInfo['driver_name'] ?>>Transportation Record</title>
                    <style>
                        @page { size: A4; margin: 10mm; }

                        body {
                            font-family: Arial, sans-serif;
                            font-size: 14px;
                            padding: 10px;
                        }

                        table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 10px;
                        }

                        th, td {
                            border: 1px solid #000;
                            padding: 5px;
                            text-align: left;
                        }

                        th {
                            background: #f2f2f2;
                        }

                        .print-header {
                            margin-bottom: 10px;
                        }

                        .print-header h3 {
                            margin: 0;
                            font-size: 18px;
                        }

                        .no-print { display:none; }
                        .overpaid { background:#f8d7da; }
                        .table-success { background:#d4edda; }
                    </style>
                </head>
                <body>
                    ${content}
                </body>
                </html>
            `);

      win.document.close();
      win.focus();
      win.print();
    }

    function other_comments() {
      var content = document.getElementById('other_comments').innerHTML;
      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
                <html>
                <head>
                    <title><?= $driverInfo['driver_name'] ?>>Transportation Record</title>
                    <style>
                        @page { size: A4; margin: 10mm; }

                        body {
                            font-family: Arial, sans-serif;
                            font-size: 14px;
                            padding: 10px;
                        }

                        table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 10px;
                        }

                        th, td {
                            border: 1px solid #000;
                            padding: 5px;
                            text-align: left;
                        }

                        th {
                            background: #f2f2f2;
                        }

                        .print-header {
                            margin-bottom: 10px;
                        }

                        .print-header h3 {
                            margin: 0;
                            font-size: 18px;
                        }

                        .no-print { display:none; }
                        .overpaid { background:#f8d7da; }
                        .table-success { background:#d4edda; }
                    </style>
                </head>
                <body>
                    ${content}
                </body>
                </html>
            `);

      win.document.close();
      win.focus();
      win.print();
    }

    function diary() {
      var content = document.getElementById('diary').innerHTML;
      var win = window.open('', '', 'width=900,height=650');

      win.document.write(`
                <html>
                <head>
                    <title><?= $driverInfo['driver_name'] ?>>Transportation Record</title>
                    <style>
                        @page { size: A4; margin: 10mm; }

                        body {
                            font-family: Arial, sans-serif;
                            font-size: 14px;
                            padding: 10px;
                        }

                        table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 10px;
                        }

                        th, td {
                            border: 1px solid #000;
                            padding: 5px;
                            text-align: left;
                        }

                        th {
                            background: #f2f2f2;
                        }

                        .print-header {
                            margin-bottom: 10px;
                        }

                        .print-header h3 {
                            margin: 0;
                            font-size: 18px;
                        }

                        .no-print { display:none; }
                        .overpaid { background:#f8d7da; }
                        .table-success { background:#d4edda; }
                    </style>
                </head>
                <body>
                    ${content}
                </body>
                </html>
            `);

      win.document.close();
      win.focus();
      win.print();
    }
</script>

<script>
  function resetOtherExpensesForm() {
    $('#formUnit')[0].reset();
    $('#other_edit_id').val('');
    $('#other_mode').val('add');
    $('#other-action-btn')
        .text('Save')
        .removeClass('btn-info')
        .addClass('btn-primary')
        .attr('data-mode', 'add');
    $('#errorAmount').text('');
    $('#errorReason').text('');
  }

  $(document).ready(function() {
    // Clear operational configurations upon closing the window
    $('#modelOtherExpenses').on('hidden.bs.modal', function() {
        resetOtherExpensesForm();
    });

    $('#formUnit').on('submit', function(e) {
        e.preventDefault();
        $.ajax({
          url: 'model/other_exp.form.php',
          dataType: 'JSON',
          data: $(this).serialize(),
          type: 'POST',
          success: function(response) {
              if (response.status) {
                const Toast = Swal.mixin({
                    toast: true,
                    position: "top-end",
                    showConfirmButton: false,
                    timer: 2000
                });

                Toast.fire({
                    icon: "success",
                    title: response.success.message
                }).then(() => {
                    location.reload();
                });

                $('#modelOtherExpenses').modal('hide');
                resetOtherExpensesForm();
              } else {
                alert('Failed to process expense: ' + (response.errors.general || 'Check inputs'));
                $('#errorAmount').text(response.errors.amount || '');
                $('#errorReason').text(response.errors.reason || '');
              }
          },
          error: function(xhr, status, error) {
              alert('Error processing request.');
          }
        });
    });
  });
</script>


<script>
  function resetForm() {
  $('#userForm')[0].reset();
  $('#edit_id').val('');

  $('#action-btn')
      .text('Save')
      .removeClass('btn-info')
      .addClass('btn-primary')
      .data('mode', 'add');

  $('#errorAmount').text('');
  $('#errorReason').text('');
  }

  $(document).ready(function() {
  $('#userForm').on('submit', function(e) {
      e.preventDefault();
      const mode = $('#action-btn').data('mode');
      $.ajax({
      url: 'model/expenses.form.php',
      dataType: 'JSON',
      data: $(this).serialize() + '&mode=' + mode,
      type: 'POST',
      success: function(response) {
          if (response.status === false) {
          $('#errorAmount').text(response.errors.amount || '');
          $('#errorReason').text(response.errors.reason || '');
          if (response.errors.general) alert(response.errors.general);
          } else {
          const Toast = Swal.mixin({
              toast: true,
              position: "top-end",
              showConfirmButton: false,
              timer: 2000,
              timerProgressBar: true,
              didOpen: (toast) => {
              toast.onmouseenter = Swal.stopTimer;
              toast.onmouseleave = Swal.resumeTimer;
              }
          });
          Toast.fire({
              icon: "success",
              title: response.success.message
          }).then(() => {
              location.reload(); // refresh page
          });

          $('#modalUser').modal('hide');
          resetForm();
          }
      },
      error: function(xhr, status, error) {
          alert('Error: ' + xhr.status + ' - ' + error);
      }
      });
  });

  $('#modalUser').on('hidden.bs.modal', function() {
      resetForm();
  });
  });
</script>
     
<script>
        // comment form submission commentForm othercommentForm
        $('#diaryForm').on('submit', function(e) {
        e.preventDefault();

        let mode = $('#diary-btn').data('mode');

        $.ajax({
            url: 'model/add_diary.php',
            type: 'POST',
            dataType: 'JSON',
            data: $(this).serialize() + '&mode=' + mode,

            success: function(response) {
            if (response.status) {

                const Toast = Swal.mixin({
                toast: true,
                position: "top-end",
                showConfirmButton: false,
                timer: 2000
                });

                Toast.fire({
                icon: "success",
                title: response.success.message
                }).then(() => {
                location.reload();
                });

                $('#modeldiary').modal('hide');
                resetDiaryForm();

            } else {
                $('#errorComment').text(response.errors.comment || '');
            }
            }
        });
        });
        // other comment
        $('#othercommentForm').on('submit', function(e) {
        e.preventDefault();
        let mode = $('#othercomment-btn').data('mode');
        $.ajax({
            url: 'model/add_othercomment.php',
            dataType: 'JSON',
            data: $(this).serialize() + '&mode=' + mode,
            type: 'POST',
            success: function(response) {
            if (response.status) {
                const Toast = Swal.mixin({
                toast: true,
                position: "top-end",
                showConfirmButton: false,
                timer: 2000
                });

                Toast.fire({
                icon: "success",
                title: response.success.message
                }).then(() => {
                location.reload(); // refresh page
                });

                $('#modelotherComment').modal('hide');
                resetForm();
            } else {
                $('#errorReason').text(response.errors.reason || '');
                $('#errorComment')
            }
            },
            error: function(xhr, status, error) {
            alert('Error__:' + xhr + status + error);
            }
        });
        });

        $(document).on('click', '.editExpenseBtn', function() {
            let id = $(this).data('id');
            let amount = $(this).data('amount');
            let reason = $(this).data('reason');

            // For standard expenses modal (#modalUser)
            $('#modalUser #edit_id').val(id);
            $('#modalUser #Amount').val(amount);
            $('#modalUser #reason').val(reason);

            $('#modalUser #action-btn')
                .text('Update')
                .removeClass('btn-primary')
                .addClass('btn-info')
                .attr('data-mode', 'edit');
        });

        $(document).on('click', '.editOtherExpenseBtn', function() {
          let id = $(this).data('id');
          let amount = $(this).data('amount');
          let reason = $(this).data('reason');

          $('#modelOtherExpenses #other_edit_id').val(id);
          $('#modelOtherExpenses #other_amount_field').val(amount);
          $('#modelOtherExpenses #other_reason_field').val(reason);
          
          $('#modelOtherExpenses #other_mode').val('edit');

          $('#modelOtherExpenses #other-action-btn')
              .text('Update')
              .removeClass('btn-primary')
              .addClass('btn-info')
              .attr('data-mode', 'edit');
        });
        //comment
        $('#commentForm').on('submit', function(e) {
        e.preventDefault();
        let mode = $('#comment-btn').data('mode');
        $.ajax({
            url: 'model/add_comment.php',
            dataType: 'JSON',
            data: $(this).serialize() + '&mode=' + mode,
            type: 'POST',
            success: function(response) {
            if (response.status) {
                const Toast = Swal.mixin({
                toast: true,
                position: "top-end",
                showConfirmButton: false,
                timer: 2000
                });

                Toast.fire({
                icon: "success",
                title: response.success.message
                }).then(() => {
                location.reload(); // refresh page
                });

                $('#modelComment').modal('hide');
                resetForm();
            } else {
                $('#errorReason').text(response.errors.reason || '');
            }
            },
            error: function(xhr, status, error) {
            alert('Error__:' + xhr + status + error);
            }
        });
        });
</script>

<!-- Quick add customer (no page reload) -->
<!-- Quick add customer (no page reload) -->
<script>
$(document).ready(function () {
  let $targetSelect = null;     // the dropdown whose button was clicked
  window.customerList = null;   // latest active customers from the server

  // Rebuild every customer dropdown from the server list
  function refreshCustomerSelects(forcedNewId) {
    // ids that existed before the refresh (used to detect the new customer)
    const oldIds = new Set();
    if ($targetSelect) {
      $targetSelect.find('option').each(function () { oldIds.add(String(this.value)); });
    }

    return $.ajax({
      url: 'model/customer_actions.php',
      type: 'POST',
      dataType: 'json',
      data: { action: 'fetch' }
    }).then(function (res) {
      if (res.status !== 'success') return;
      const list = res.data;
      window.customerList = list;

      // work out which customer is the new one
      let newId = forcedNewId ? String(forcedNewId) : null;
      if (!newId) {
        const added = list.find(c => !oldIds.has(String(c.id)));
        if (added) newId = String(added.id);
      }

      $('select.select-customers').each(function () {
        const $sel = $(this);
        const isTarget = $targetSelect && this === $targetSelect[0];
        const keep = $sel.val();            // keep whatever was chosen

        $sel.empty().append(new Option('--select--', '', false, false));
        list.forEach(function (c) {
          $sel.append(new Option(c.fullname, c.id, false, false));
        });

        $sel.val(isTarget && newId ? newId : keep).trigger('change');
      });
    });
  }

  // open the modal
  $(document).on('click', '.quickAddCustomerBtn', function () {
    $targetSelect = $(this).closest('td').find('select.select-customers');
    $('#quickCustomerForm')[0].reset();
    $('#qc_errorPhone').text('');
    $('#quickCustomerModal').modal('show');
  });

  // save the customer
  $('#quickCustomerForm').on('submit', function (e) {
    e.preventDefault();
    $('#qc_errorPhone').text('');
    $('#qc_saveBtn').prop('disabled', true);

    $.ajax({
      url: 'model/customer_actions.php',
      type: 'POST',
      dataType: 'json',
      data: $(this).serialize() + '&action=add&email='
    }).done(function (res) {
      if (res.status === 'success') {
        refreshCustomerSelects(res.id).always(function () {
          $('#quickCustomerModal').modal('hide');
          Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 1500 })
              .fire({ icon: 'success', title: 'Customer added and selected' });
        });
      } else if (res.field === 'phone') {
        $('#qc_errorPhone').text(res.message);
      } else {
        Swal.fire({ icon: 'error', title: 'Failed', text: res.message });
      }
    }).fail(function (xhr) {
      console.log(xhr.responseText);
      Swal.fire({ icon: 'error', title: 'Server Error', text: 'Please try again.' });
    }).always(function () {
      $('#qc_saveBtn').prop('disabled', false);
    });
  });

  // rows added later with "Add Person" get the latest list too
  $('#addRow').on('click', function () {
    if (!window.customerList) return;       // nothing new was added yet
    const $sel = $('#tableBody tr').last().find('select.select-customers');
    $sel.empty().append(new Option('--select--', '', false, false));
    window.customerList.forEach(function (c) {
      $sel.append(new Option(c.fullname, c.id, false, false));
    });
    $sel.val('').trigger('change');
  });
});
</script>

<script>
document.addEventListener('click', function (e) {
  const btn = e.target.closest('.kuduPrintBtn');
  if (btn) printKuduSection(btn.dataset.kudu);
});

function printKuduSection(kuduName) {
  // collect only the rows that belong to this Kudu market
  const rows = Array.from(document.querySelectorAll('tr[data-kudu-group]'))
    .filter(r => r.dataset.kuduGroup === kuduName);

  if (!rows.length) {
    alert('Could not find data for Kudu market: ' + kuduName);
    return;
  }

  const rowsHtml = rows.map(r => r.outerHTML).join('');

  const fullContent = `
    <div class="print-header">
      <center><h1>BASHIR MADAKI TRANSPORTATION RECORD</h1></center>
      <h3>Kudu Market: ${kuduName}</h3>
      <table>
        <tr>
          <th>Driver</th>
          <th>Yan Waju</th>
          <th>Motor No</th>
          <th>Date</th>
        </tr>
        <tr>
          <td><?= !empty($driverInfo['driver_name']) ? $driverInfo['driver_name'] : '' ?></td>
          <td><?= !empty($driverInfo['yan_waju']) ? $driverInfo['yan_waju'] : '' ?></td>
          <td><?= !empty($driverInfo['bossno']) ? $driverInfo['bossno'] : '' ?></td>
          <td><?= !empty($driverInfo['deliverydate']) ? $driverInfo['deliverydate'] : '' ?></td>
        </tr>
      </table>
    </div>
    <table>
      <tbody>${rowsHtml}</tbody>
    </table>`;

  const win = window.open('', '', 'width=900,height=650');
  win.document.write(`
    <!DOCTYPE html>
    <html>
    <head>
      <title>Kudu Market - ${kuduName}</title>
      <style>
        @page { size: A4; margin: 10mm; }
        body { font-family: Arial, sans-serif; font-size: 14px; padding: 10px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #000; padding: 5px; text-align: left; }
        th { background: #f2f2f2; }
        .print-header { margin-bottom: 10px; }
        .print-header h3 { margin: 10px 0; font-size: 18px; }
        .no-print { display: none; }
      </style>
    </head>
    <body>${fullContent}</body>
    </html>`);
  win.document.close();
  win.focus();
  win.print();
}
</script>