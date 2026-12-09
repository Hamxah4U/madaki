<?php
require 'Database.php';

header('Content-Type: application/json');

function respond(array $payload)
{
  echo json_encode($payload);
  exit;
}

if (!isset($_POST['driverID'])) {
  respond(['status' => false, 'errors' => ['general' => 'Invalid request']]);
}

// ---------- Helpers ----------
function numOrNull($value) {
  return (isset($value) && $value !== '') ? (float)$value : null;
}

function numOrZero($value) {
  return (isset($value) && $value !== '') ? (float)$value : 0;
}

// ---------- Read input ----------
$driverID          = (int)$_POST['driverID'];
$driver_name       = trim($_POST['driver_name'] ?? '');
$bossno            = trim($_POST['bossno'] ?? '');
$driver_amount     = numOrNull($_POST['driver_amount'] ?? null);
$amount_per_animal = numOrNull($_POST['amount_per_animal'] ?? null);
$first_payment     = numOrZero($_POST['first_payment'] ?? null);
$second_payment    = numOrZero($_POST['second_payment'] ?? null);
$third_payment     = numOrZero($_POST['third_payment'] ?? null);
$yan_waju          = trim($_POST['yan_waju'] ?? '');
$agent             = (isset($_POST['agent']) && $_POST['agent'] !== '') ? (int)$_POST['agent'] : null;
$deliverydate      = (isset($_POST['deliverydate']) && $_POST['deliverydate'] !== '') ? $_POST['deliverydate'] : null;
$other_cost        = (isset($_POST['other_cost']) && $_POST['other_cost'] !== '') ? $_POST['other_cost'] : null;

// ---------- Build animal lines (animal_id => price) ----------
$errors  = [];
$animals = $_POST['animal'] ?? [];
$prices  = $_POST['animal_price'] ?? [];
$lines   = [];

if (!is_array($animals)) { $animals = []; }
if (!is_array($prices))  { $prices  = []; }

foreach ($animals as $i => $animalId) {
  if ($animalId === '' || $animalId === null) {
    continue; // skip empty rows
  }

  $animalId = (int)$animalId;
  $price    = (isset($prices[$i]) && $prices[$i] !== '') ? (float)$prices[$i] : 0;

  if ($price < 0) {
    $errors['animals'] = 'Price cannot be negative';
    break;
  }

  if (isset($lines[$animalId])) {
    $errors['animals'] = 'The same animal was selected twice';
    break;
  }

  $lines[$animalId] = $price;
}

if (!empty($errors)) {
  respond(['status' => false, 'errors' => $errors]);
}

// ---------- Save (driver + animals in one transaction) ----------
try {
  $db->conn->beginTransaction();

  // 1) Driver info
  $stmt = $db->conn->prepare(
    'UPDATE transportation SET
        other_cost = :other_cost,
        deliverydate = :deliverydate,
        agent = :agent,
        first_payment = :first_payment,
        second_payment = :second_payment,
        third_payment = :third_payment,
        driver_name = :driver_name,
        bossno = :bossno,
        driver_amount = :driver_amount,
        amount_per_animal = :amount_per_animal,
        yan_waju = :yan_waju
     WHERE id = :id'
  );
  $stmt->execute([
    ':other_cost'        => $other_cost,
    ':deliverydate'      => $deliverydate,
    ':agent'             => $agent,
    ':first_payment'     => $first_payment,
    ':second_payment'    => $second_payment,
    ':third_payment'     => $third_payment,
    ':driver_name'       => $driver_name,
    ':bossno'            => $bossno,
    ':driver_amount'     => $driver_amount,
    ':amount_per_animal' => $amount_per_animal,
    ':yan_waju'          => $yan_waju,
    ':id'                => $driverID,
  ]);

  // 2) Animals: find the ones that were removed in the form
  $existingStmt = $db->conn->prepare('SELECT animal_id FROM transportation_animals WHERE transportation_id = ?');
  $existingStmt->execute([$driverID]);
  $existing = array_map('intval', $existingStmt->fetchAll(PDO::FETCH_COLUMN));

  $toRemove = array_values(array_diff($existing, array_keys($lines)));

  if (!empty($toRemove)) {
    // Do not allow removing an animal that customers on this driver already use
    $in = implode(',', array_fill(0, count($toRemove), '?'));
    $usedStmt = $db->conn->prepare(
      "SELECT DISTINCT d.Department
       FROM transportation_expenses te
       JOIN department_tbl d ON d.deptID = te.animal_id
       WHERE te.transportation_id = ? AND te.animal_id IN ($in)"
    );
    $usedStmt->execute(array_merge([$driverID], $toRemove));
    $used = $usedStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($used)) {
      $db->conn->rollBack();
      respond([
        'status' => false,
        'errors' => ['animals' => 'Cannot remove animal(s) already used by customers: ' . implode(', ', $used)],
      ]);
    }

    $delStmt = $db->conn->prepare("DELETE FROM transportation_animals WHERE transportation_id = ? AND animal_id IN ($in)");
    $delStmt->execute(array_merge([$driverID], $toRemove));
  }

  // 3) Animals: insert new ones, update prices of existing ones
  $upsert = $db->conn->prepare(
    'INSERT INTO transportation_animals (transportation_id, animal_id, price)
     VALUES (:tid, :aid, :price)
     ON DUPLICATE KEY UPDATE price = VALUES(price)'
  );
  foreach ($lines as $animalId => $price) {
    $upsert->execute([
      ':tid'   => $driverID,
      ':aid'   => $animalId,
      ':price' => $price,
    ]);
  }

  $db->conn->commit();

  logUserActivity('UPDATE', 'transportation table', "updated driver info: $driverID.");
  respond([
    'status'  => true,
    'success' => ['message' => 'Driver info updated successfully'],
  ]);

} catch (Exception $e) {
  if ($db->conn->inTransaction()) {
    $db->conn->rollBack();
  }
  error_log('updatedriverinfo.php error: ' . $e->getMessage());
  respond([
    'status' => false,
    'errors' => ['driver_name' => 'Could not save. Please try again.'],
  ]);
}