<?php
require "connecter.php";
$command_id=$_POST["command_id"];
$client_id=$_POST["client_id"];
$command_date=$_POST["command_date"];
$total_price=$_POST["total_price"];
$article_quantity=$_POST["article_quantity"];
$sql = "UPDATE command SET client_id='$client_id',command_date='$command_date', total_price='$total_price'  WHERE command_id = '$command_id'";
$con->query($sql);
header("location:command.php");
 ?> 