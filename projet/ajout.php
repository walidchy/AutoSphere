<?php
require "connecter.php";
if (isset($_POST["btn"])) {
$client_id = $_POST['client_id'];
$client_name = $_POST['client_name'];
$client_address = $_POST['client_address'];
$client_phone = $_POST['client_phone'];
$client_email = $_POST['client_email'];
$sqll = "INSERT INTO client (client_id,client_name,client_address, client_phone, client_email) VALUES ('$client_id','$client_name', '$client_address', '$client_phone' , '$client_email')";
$con->query($sqll);
header("location:client.php");
echo "<script>alert('bien ajouter')</script>";
        }
?>