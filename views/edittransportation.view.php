<?php
		require 'model/Database.php';    
        require 'partials/security.php'; 
        require 'partials/header.php';

    $driverID = $_GET['id'] ?? null;
    if(!$driverID){
      header('Location: /transportation');
      exit;
    }

   $stmt = $db->conn->prepare('SELECT * FROM transportation WHERE id = :id');
   $stmt->execute(['id' => $driverID]);
    $driver = $stmt->fetch(PDO::FETCH_ASSOC);

    // Animals + prices already saved for this driver
    $taStmt = $db->conn->prepare('SELECT animal_id, price FROM transportation_animals WHERE transportation_id = :id ORDER BY id');
    $taStmt->execute(['id' => $driverID]);
    $driverAnimalRows = $taStmt->fetchAll(PDO::FETCH_ASSOC);

    // Keep one empty row when the driver has no animals yet
    if (empty($driverAnimalRows)) {
      $driverAnimalRows = [['animal_id' => '', 'price' => '']];
    }

    // All animals (active ones, plus any inactive animal this driver already uses)
    $selectedIds = array_map('intval', array_column($driverAnimalRows, 'animal_id'));
    $allAnimals = $db->conn->query("SELECT deptID, Department, Status FROM `department_tbl` ORDER BY Department")->fetchAll(PDO::FETCH_ASSOC);

    // Builds the <option> list for one animal row
    $animalOptionsFor = function ($selectedId) use ($allAnimals, $selectedIds) {
      $html = '<option value="">-- select animal --</option>';
      foreach ($allAnimals as $a) {
        if ($a['Status'] !== 'Active' && !in_array((int)$a['deptID'], $selectedIds, true)) {
          continue;
        }
        $sel = ((string)$selectedId === (string)$a['deptID']) ? 'selected' : '';
        $html .= '<option value="' . (int)$a['deptID'] . '" ' . $sel . '>' . htmlspecialchars($a['Department']) . '</option>';
      }
      return $html;
    };
?>
 

  <!-- Page Wrapper -->
<div id="wrapper">
  <!-- Sidebar -->
  <?php require 'partials/sidebar.php' ?>

    <!-- Content Wrapper -->
  <div id="content-wrapper" class="d-flex flex-column">
		<!-- Main Content -->
		<div id="content">

			<!-- Topbar -->
			<?php
					require 'partials/nav.php';
			?>

			<!-- Begin Page Content -->
			<div class="container-fluid">

					<!-- Page Heading -->
					<div class="d-sm-flex align-items-center justify-content-between mb-4">
							<h1 class="h3 mb-0 text-info">Edit Transportation Window</h1>
              <a href="/billing">
                <!-- <button class="btn btn-primary" type="button" data-toggle="modal" data-target="#modelProduct"><strong>Billing</strong></button> -->
              </a>
					</div>

					<!-- Content Row -->
					<form id="addTransaction">
            <input type="hidden" name="driverID" value="<?= $driverID ?>">

            <div class="form-row">
              <div class="form-group col-md-6">
                <label><strong>Driver Fullname:</strong></label>
                <input  type="text" name="driver_name" class="form-control" value="<?= $driver['driver_name'] ?>" />
								<small class="text-danger" id="errorName"></small>
              </div>
              <div class="form-group col-md-6">
                <label><strong>Boss Number:</strong></label>
                <input name="bossno" type="text" id="bossno" class="form-control" value="<?= $driver['bossno'] ?>" />
                <small class="text-danger" id="errorBossNo"></small>
              </div>
            </div>

            <div class="form-row">
              <div class="form-group col-md-4">
                <label><strong>Cost of Driver (₦):</strong></label>
                <input type="number" name="driver_amount" id="" class="form-control" value="<?= $driver['driver_amount'] ?>">
                <small class="text-danger" id="errorDriverAmount"></small>
              </div>

              <div class="form-group col-md-4">
                <label><strong>Other Cost(₦):</strong></label>
                <input type="number" name="other_cost" id="" class="form-control" value="<?= $driver['other_cost'] ?>">
              </div>

              <div class="form-group col-md-4">
                <label><strong>Cost price per animal (₦):</strong></label>
                <input type="number" name="amount_per_animal" id="" class="form-control" value="<?= $driver['amount_per_animal'] ?>">
               <small class="text-danger" id="errorAmountPerAnimal"></small>
              </div>
            </div>

            <div class="form-row">
              <div class="form-group col-md-4">
                <label><strong>First Deposit (₦):</strong></label>
                <input type="number" name="first_payment" id="" class="form-control" value="<?= $driver['first_payment'] ?>">
                <small class="text-danger" id="errorDriverAmount"></small>
              </div>

              <div class="form-group col-md-4">
                <label><strong>Second Deposit (₦):</strong></label>
                <input type="number" name="second_payment" id="" class="form-control" value="<?= $driver['second_payment'] ?>">
               <small class="text-danger" id="errorAmountPerAnimal"></small>
              </div>

              <div class="form-group col-md-4">
                <label><strong>Third Deposit (₦):</strong></label>
                <input type="number" name="third_payment" id="" class="form-control" value="<?= $driver['third_payment'] ?>">
               <small class="text-danger" id="errorAmountPerAnimal"></small>
              </div>
            </div>

             <div class="form-row">
              <div class="form-group col-md-4">
                <label><strong>Yan Waju:</strong></label>
                <input type="text" name="yan_waju" id="" class="form-control" value="<?= $driver['yan_waju'] ?>">
                <!-- <textarea name="yan_waju" id="" class="form-control"></textarea> -->
                <small class="text-danger" id="errorYanWaju"></small>
              </div>

              <div class="form-group col-md-4">
                <label for=""><strong>Agent:</strong></label>
                <select name="agent" id="" class="form-control">
                  <option value="">--select--</option>
                  <?php
                  $stmt = $db->conn->prepare("SELECT * FROM `users_tbl` where `Role` = 'Agent'");
                  $stmt->execute();
                  $rows = $stmt->fetchAll();
                  foreach($rows as $row): ?>
                    <option value="<?= $row['userID'] ?>" <?= ($row['userID'] == $driver['agent']) ? 'selected' : '' ?>><?= $row['Fullname'] ?></option>
                  <?php endforeach ?>
                </select>
              </div>
              <div class="form-group col-md-4">
                <label for=""><strong>Delivery Date:</strong></label>
                <input type="date" name="deliverydate" id="" class="form-control" value="<?= $driver['deliverydate'] ?>">
              </div>
            </div>

            <h6 class="mt-3"><strong>Animals &amp; Prices</strong></h6>
            <div id="animalRows">
              <?php foreach ($driverAnimalRows as $ar): ?>
              <div class="form-row animal-row">
                <div class="form-group col-md-5">
                  <select name="animal[]" class="form-control">
                    <?= $animalOptionsFor($ar['animal_id']) ?>
                  </select>
                </div>
                <div class="form-group col-md-5">
                  <input type="number" step="any" min="0" name="animal_price[]" class="form-control" placeholder="Price (₦)" value="<?= $ar['price'] !== '' ? (float)$ar['price'] : '' ?>">
                </div>
                <div class="form-group col-md-2">
                  <button type="button" class="btn btn-danger btn-block remove-row">&times;</button>
                </div>
              </div>
              <?php endforeach ?>
            </div>
            <small class="text-danger" id="errorAnimals"></small><br>
            <button type="button" id="addAnimalRow" class="btn btn-secondary btn-sm mb-3">+ Add another animal</button>
            <br>

            <button type="submit" class="btn btn-info mb-3"><strong>Update</strong></button>
          </form>
            
          <div id="paid_di" class="transaction_table"></div>

			</div>
		</div>
		<!-- End of Main Content -->
<?php  require 'partials/footer.php'; ?>

<script>
  $(document).ready(function(){

    // add a row (clone the first one, clear its values)
    $('#addAnimalRow').on('click', function(){
      const $row = $('#animalRows .animal-row:first').clone();
      $row.find('select').val('');
      $row.find('input').val('');
      $('#animalRows').append($row);
    });

    // remove a row (always keep at least one)
    $(document).on('click', '.remove-row', function(){
      if ($('#animalRows .animal-row').length > 1) {
        $(this).closest('.animal-row').remove();
      } else {
        // last row: just clear it
        $(this).closest('.animal-row').find('select, input').val('');
      }
    });

    $('#addTransaction').on('submit', function(e){
      e.preventDefault();
      $('.text-danger').text('');
      $.ajax({
        url: 'model/updatedriverinfo.php',
        dataType: 'JSON',
        type: 'POST',
        data: $(this).serialize(),
        success: function(response){
          if(response.status){
					const Toast = Swal.mixin({
							toast: true,
							position: "top-end",
							showConfirmButton: false,
							timer: 3000,
							timerProgressBar: true,
							didOpen: (toast) => {
								toast.onmouseenter = Swal.stopTimer;
								toast.onmouseleave = Swal.resumeTimer;
							}
						});
						Toast.fire({
							icon: "info",
							title: 'Driver info updated successfully!',
						}).then(() => {
              location.reload();
            });

          }else{
						
            $('#errorName').text(response.errors.driver_name || '');
            $("#errorBossNo").text(response.errors.bossno || '');
            $('#errorDriverAmount').text(response.errors.driver_amount || '');
            $('#errorAmountPerAnimal').text(response.errors.amount_per_animal || '');
            $('#errorAnimals').text(response.errors.animals || '');
            if (response.errors.general) alert(response.errors.general);
          }
        },
        error: function(xhr, status, error){
          alert('error:' + xhr + status + error);
        }
      });
    });
  });
</script>