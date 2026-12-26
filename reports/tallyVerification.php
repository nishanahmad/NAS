<?php
session_start();
if(isset($_SESSION["user_name"]))
{
	// Redirect before doing any work, so a search builds the page only once
	if(isset($_POST['date']))
	{
		header('Location: tallyVerification.php?date='.urlencode($_POST['date']));
		exit;
	}

	$date = isset($_GET['date']) ? date("Y-m-d", strtotime($_GET['date'])) : date("Y-m-d");

	require '../connect.php';
	require '../sales/listHelper.php';
	require '../navbar.php';
	require 'forwardModal.php';
  
	$productMap = getProductDetails($con);
	$clientTypeMap = getClientType($con);
	$rateMap = getRatesForDate($con,$date);
	$cdMap = getCDForDate($con,$date);
	$wdMap = getWDForDate($con,$date);	


	$arObjects = mysqli_query($con, "SELECT * FROM ar_details ORDER BY name ASC" ) or die(mysqli_error($con));	
	foreach($arObjects as $ar)
	{
		$arMap[$ar['id']]['name'] = $ar['name']; 
		$arMap[$ar['id']]['type'] = $ar['type']; 
	}
				
	$userObjects = mysqli_query($con, "SELECT * FROM users" ) or die(mysqli_error($con));
	foreach($userObjects as $user)
		$userMap[$user['user_id']] = $user['user_name'];
		
	$salesList = mysqli_query($con, "SELECT * FROM nas_sale WHERE deleted IS NULL AND entry_date = '$date' ORDER BY bill_no ASC" ) or die(mysqli_error($con));
	
	// Verified / forwarded status for all of the day's sales, one query each
	$verifiedMap = [];
	$result = mysqli_query($con, "SELECT c.sale, c.checked_by
		FROM nas_sale s JOIN tally_sale_check c ON c.sale = s.sales_id
		WHERE s.deleted IS NULL AND s.entry_date = '$date' AND c.status = 'LOCKED'") or die(mysqli_error($con));
	foreach($result as $row)
		$verifiedMap[$row['sale']] = $row['checked_by'];

	$forwardMap = [];
	$result = mysqli_query($con, "SELECT f.sale, f.forwarded_by, f.status
		FROM nas_sale s JOIN tally_check_forwards f ON f.sale = s.sales_id
		WHERE s.deleted IS NULL AND s.entry_date = '$date'") or die(mysqli_error($con));
	foreach($result as $row)
	{
		if($row['status'])
			$forwardMap[$row['sale']] = $row['forwarded_by'];
	}
?>
<html>
<head>
	<title>Tally Verification Page</title>
	<link href="../css/styles.css" rel="stylesheet" type="text/css">
	<link href="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.min.css" rel="stylesheet" type="text/css">
	<script src="https://code.jquery.com/jquery-3.5.1.min.js" integrity="sha256-9/aliU8dGd2tb6OSsuzixeV4y/faTqgFtohetphbbj0=" crossorigin="anonymous"></script>
	<script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js" integrity="sha256-VazP97ZCwtekAsvgPBSUwPFKdrwD3unUfSGVYrahUqU=" crossorigin="anonymous"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.3.1/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.tablesorter/2.31.3/js/jquery.tablesorter.min.js"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.tablesorter/2.31.3/js/jquery.tablesorter.widgets.min.js"></script>	
    <style> 
        .header { 
            position: sticky; 
            top:0; 
        } 
		.green{
			font-weight:bold;
			font-style:italic;
			color:LimeGreen			
		}
		.red{
			font-weight:bold;
			font-style:italic;
			color:red			
		}	
	</style> 
	
</head>
<body>
<nav class="navbar navbar-light bg-light sticky-top bottom-nav">
	<div style="float:left;margin-left:20px;">
		<form action="salesSummary.php">				
			<button type="submit" class="btn" style="background-color:#54698D;color:white;">
				<i class="fa fa-arrow-left"></i>&nbsp;&nbsp;Reports
			</button>				
		</form>
	</div>
	<span class="navbar-brand" style="font-size:25px;margin-right:45%;"><img src="../images/tallyLogo.jpg"/><span>
</nav>
<div align="center">
<br><br>
<form method="post" action="" autocomplete="off">
	<div class="row" style="margin-left:40%">
		<div class="col col-md-3">
			<div class="input-group">
				<span class="input-group-text col-md-5"><i class="far fa-calendar-alt"></i>&nbsp;Date</span>
				<input type="text" required name="date" id="date" class="form-control" value="<?php echo date('d-m-Y',strtotime($date)); ?>">
			</div>
		</div>
		<div class="col col-md-3">
			<div class="input-group">
				<input type="submit" class="btn" style="background-color:#54698D;color:white;" value="Search">		
			</div>
		</div>		
	</div>
</form>
<br>
<table class="maintable table table-hover table-bordered" style="width:75%;margin-left:40px;">
<thead style="position: sticky;top: 0">
	<tr class="table-success">
		<th style="text-align:left;" class="header" scope="col"><i class="far fa-file-alt"></i> Bill</th>
		<th style="text-align:left;" class="header" scope="col"><i class="fa fa-map-o"></i> AR</th>
		<th style="text-align:left;" class="header" scope="col"><i class="fa fa-address-card-o"></i> Customer</th>	
		<th style="width:100px;text-align:left;" class="header" scope="col"><i class="fa fa-shield"></i> Product</th>	
		<th style="width:70px;text-align:center" class="header" scope="col"><i class="fab fa-buffer"></i> Qty</th>
		<th style="width:12%;text-align:center" class="header" scope="col"><i class="fa fa-rupee-sign"></i> Approx.</th>
		<th class="header" scope="col">VerifiedBy</th>
		<th class="header" scope="col">ForwardedBy</th>
	</tr>
</thead>
<?php
			
	foreach($salesList as $sale)
	{
		if(isset($rateMap[$sale['product']]))
			$rate = $rateMap[$sale['product']];
		else
			$rate = 0;
		
		if(isset($cdMap[$sale['product']][$sale['ar_id']]))
			$cd = $cdMap[$sale['product']][$sale['ar_id']];
		else
			$cd = 0;
		
		if(isset($wdMap[$sale['product']]) && ($clientTypeMap[$sale['ar_id']] == 'AR' || $clientTypeMap[$sale['ar_id']] == 'SR'))
			$wd = $wdMap[$sale['product']];
		else
			$wd = 0;
		
		$finalRate = $rate - $cd - $wd - $sale['discount'];																					?>		
		
		<tr id="<?php echo $sale['sales_id'];?>">
			<td><?php echo $sale['bill_no'];?></td>
			<td><?php echo $arMap[$sale['ar_id']]['name'];?></td>
			<td><?php echo $sale['customer_name'];?></td>
			<td><?php echo $productMap[$sale['product']]['name'];?></td>
			<td style="text-align:center"><b><?php echo $sale['qty'] - $sale['return_bag'];?></b></td>
			<td><?php echo $finalRate * ($sale['qty'] - $sale['return_bag']) - $sale['order_no'] .'/-';?></td>																													<?php
			
			if(isset($verifiedMap[$sale['sales_id']]))
			{		
				$userId = $verifiedMap[$sale['sales_id']];																																?>
				<td style="text-align:center"><font style="font-weight:bold;font-style:italic;"><?php echo $userMap[$userId];?></font></td>																	<?php
			}
			else
			{																																										?>
				<td style="text-align:center"><button class="btn btn-sm" value="<?php echo $sale['sales_id'];?>" style="background-color:#228B22;color:white;" onclick="callAjax(this.value)"><i class="fas fa-check"></i> Verify</button></td>																											<?php			
			}
			
			if(isset($forwardMap[$sale['sales_id']]))
			{		
				$userId = $forwardMap[$sale['sales_id']];																																?>
				<td style="text-align:center"><font style="font-weight:bold;font-style:italic;"><?php echo $userMap[$userId];?></font></td>																	<?php
			}
			else
			{																																										?>
				<td style="text-align:center"><a href="#" class="btn btn-sm forwardRow" role="button" style="background-color:#E6717C;color:white;" data-id="<?php echo $sale['sales_id'];?>" data-toggle="modal" data-target="#forwardModal"><i class="fas fa-arrow-right"></i> Forward</a></td><?php
			}			
			?>
		</tr>																																										<?php	
	}																																												?>	
</table>
<br><br><br><br><br><br>
</div>
<script>
	$(document).ready(function() {
		$(".maintable").tablesorter(); 
		var $table = $('.maintable');
		
		var pickerOpts = { dateFormat:"dd-mm-yy"}; 
		$( "#date" ).datepicker(pickerOpts);


		$('.forwardRow').click(function(){
			var forwardId = $(this).data('id');
			$("#forwardIdModal").val(forwardId);
		});	

		$('#forwardbtn').click(function(){
			var fId = $( "#forwardIdModal" ).val();
			var remarks = $( "#remarks" ).val();
			$.ajax({
				type: "POST",
				url: "ajax/forwardVerification.php",
				data:'forwardId='+fId + '&remarks=' + remarks,
				success: function(response){
					if(response != false){
						$('#'+response).find('td').eq(7).text('Forwarded!');
						$('#'+response).find('td').eq(7).addClass("red");
						$("#remarks").val('');
						$('#forwardModal').hide();
						$('body').removeClass('modal-open');
						$('.modal-backdrop').remove();
					}
					else{
						alert('Some error occured !!!');
						return false;
					}
				}
			});	  
		});		
	});
	
	function callAjax(saleId){
		$.ajax({
			type: "POST",
			url: "ajax/updateSaleTally.php",
			data:'saleId='+saleId,
			success: function(response){
				if(response != false){
					$('#'+response).find('td').eq(6).text('VERIFIED!');
					$('#'+response).find('td').eq(6).addClass("green");
				}
				else{
					alert('Some error occured. Try again');
					location.reload();
				}
			}
		});	  
	}
</script>
</body>			
<?php
}
else
	header("Location:../index.php");
?>