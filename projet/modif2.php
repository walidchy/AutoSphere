<?php
require "connecter.php";
$id=$_POST["client_id"];
$name=$_POST["client_name"];
$adresse=$_POST["client_address"];
$phone=$_POST["client_phone"];
$email=$_POST["client_email"];
$sql = "UPDATE client SET client_name='$name',client_address='$adresse', client_phone='$phone',client_email='$email'  WHERE client_id = '$id'";
$con->query($sql);
header("location:client.php");
 ?> 