<?php
session_start();
header('Content-Type: application/json');

if(!isset($_SESSION['user_name']))
{
	echo json_encode(['status' => 'error', 'value' => 'Please log in again']);
	exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try
{
	require '../connect.php';

	$number = $_POST['number'] ?? '';
	$driver = $_POST['driver'] ?? '';
	$phone = $_POST['phone'] ?? '';
	$license = ($_POST['license_no'] ?? '') ?: null;
	$type = ($_POST['vehicle_type'] ?? '') ?: null;
	$area = ($_POST['vehicle_area'] ?? '') ?: null;

	$stmt = mysqli_prepare($con, "INSERT INTO truck_details
		(number, driver, phone, license_no, vehicle_type, vehicle_area)
		VALUES (?, ?, ?, ?, ?, ?)");
	mysqli_stmt_bind_param($stmt, 'ssssss', $number, $driver, $phone, $license, $type, $area);
	mysqli_stmt_execute($stmt);

	echo json_encode(['status' => 'success']);
}
catch(mysqli_sql_exception $e)
{
	echo json_encode(['status' => 'error', 'value' => $e->getMessage()]);
}