<?php
require 'Database.php';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['status' => false, 'errors' => ['driver_name' => 'Invalid request']]);
  exit;
}

// ---------- Helpers ----------
function numOrNull($value) {
  return (isset($value) && $value !== '') ? (float)$value : null;
}

function numOrZero($value) {
  return (isset($value) && $value !== '') ? (float)$value : 0;
}

// ---------- Read input ----------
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

$errors  = [];
$success = [];

// ---------- Validate driver ----------
if ($driver_name === '') {
  $errors['driver_name'] = 'Driver name is required';
}

if ($bossno === '') {
  $errors['bossno'] = 'Boss number is required';
}

// ---------- Build animal lines (animal => price) ----------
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

if (empty($lines) && empty($errors['animals'])) {
  $errors['animals'] = 'Add at least one animal';
}

// ---------- Save ----------
if (empty($errors)) {
  $user = $_SESSION['userID'] ?? null;

  try {
    $db->conn->beginTransaction();

    $stmt = $db->conn->prepare(
      'INSERT INTO `transportation`
        (`driver_name`, `bossno`, `date_record`, `time_record`, `driver_amount`, `amount_per_animal`,
         `first_payment`, `second_payment`, `third_payment`, `yan_waju`, `created_by`, `agent`,
         `deliverydate`, `other_cost`)
       VALUES
        (:driver_name, :bossno, CURDATE(), CURTIME(), :driver_amount, :amount_per_animal,
         :first_payment, :second_payment, :third_payment, :yan_waju, :created_by, :agent,
         :deliverydate, :other_cost)'
    );

    $stmt->execute([
      ':driver_name'       => $driver_name,
      ':bossno'            => $bossno,
      ':driver_amount'     => $driver_amount,
      ':amount_per_animal' => $amount_per_animal,
      ':first_payment'     => $first_payment,
      ':second_payment'    => $second_payment,
      ':third_payment'     => $third_payment,
      ':yan_waju'          => $yan_waju,
      ':created_by'        => $user,
      ':agent'             => $agent,
      ':deliverydate'      => $deliverydate,
      ':other_cost'        => $other_cost,
    ]);

    $transportId = $db->conn->lastInsertId();

    $lineStmt = $db->conn->prepare(
      'INSERT INTO `transportation_animals` (`transportation_id`, `animal_id`, `price`)
       VALUES (:transportation_id, :animal_id, :price)'
    );

    foreach ($lines as $animalId => $price) {
      $lineStmt->execute([
        ':transportation_id' => $transportId,
        ':animal_id'         => $animalId,
        ':price'             => $price,
      ]);
    }

    $db->conn->commit();

    logUserActivity('CREATE', 'transportation table', "Added a new driver named '$driver_name'.");
    $success['message'] = 'Driver added successfully';

  } catch (Exception $e) {
    if ($db->conn->inTransaction()) {
      $db->conn->rollBack();
    }
    error_log('add_driver.php error: ' . $e->getMessage());
    $errors['driver_name'] = 'Could not save. Please try again.';
  }
}

// ---------- Respond ----------
if (count($errors) > 0) {
  echo json_encode([
    'status' => false,
    'errors' => $errors,
  ]);
} else {
  echo json_encode([
    'status' => true,
    'success' => $success,
  ]);
}

?>

<?php
/* require 'Database.php';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
  $driver_name = $_POST['driver_name'];
  $bossno = $_POST['bossno'];
  $driver_amount = $_POST['driver_amount'];
  $amount_per_animal = $_POST['amount_per_animal'];
  $first_payment = $_POST['first_payment'];
  $second_payment = $_POST['second_payment'];
  $third_payment = $_POST['third_payment'];
  $agent = $_POST['agent'];
  $deliverydate = $_POST['deliverydate'];
  $other_cost = isset($_POST['other_cost']) && $_POST['other_cost'] !== '' ? $_POST['other_cost'] : null;
  

  $errors = [];
  $success = [];
    
  if(empty($driver_name)){
    $errors['driver_name'] = 'Driver name is required';
  }

  if(empty($bossno)){
    $errors['bossno'] = 'Boss number is required';
  }

  // if(empty($driver_amount)){
  //   $errors['driver_amount'] = 'Driver amount is required';
  // }

  // if(empty($amount_per_animal)){
  //   $errors['amount_per_animal'] = 'Amount per animal is required';
  // }


    if(empty($errors)){
      session_start();
      $user = $_SESSION['userID'];
      $stmt = $db->conn->prepare('INSERT INTO `transportation` (`driver_name`, `bossno`, `date_record`, `time_record`, `driver_amount`, `amount_per_animal`, `first_payment`, `second_payment`, `third_payment`, `yan_waju`, `created_by`,`agent`, `deliverydate`,`other_cost`) 
      VALUES (:driver_name, :bossno, CURDATE(), CURTIME(), :driver_amount, :amount_per_animal, :first_payment, :second_payment, :third_payment, :yan_waju, :created_by, :agent, :deliverydate, :other_cost ) ');
      $result = $stmt->execute([
        ':driver_name' => $driver_name,
        ':bossno' => $bossno,
        ':driver_amount' => $driver_amount,
        ':amount_per_animal' => $amount_per_animal,
        ':first_payment' => $first_payment,
        ':second_payment' => $second_payment,
        ':third_payment' => $third_payment,
        ':yan_waju' => $_POST['yan_waju'],
        ':created_by' => $user,
        ':agent' => $agent,
        ':deliverydate' => $deliverydate,
        ':other_cost' => $other_cost
      ]);


      if($result){
        logUserActivity('CREATE', 'transportation table', "Added a new driver named '$driver_name'.");
        $success['message'] = 'Driver added successfully';
      }
    }

    if(count($errors) > 0){
        echo json_encode([
            'status' => false,
            'errors' => $errors
        ]);
    }else{
        echo json_encode([
            'status' => true,
            'success' => $success
        ]);
    }
} */
