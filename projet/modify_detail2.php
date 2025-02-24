<?php
require "connecter.php";
$detail_id=$_POST["detail_id"];
$command_id=$_POST["command_id"];
$article_id=$_POST["article_id"];
$quantity_ordered=$_POST["quantity_ordered"];
$unit_price=$_POST["unit_price"];
$sql = "UPDATE details SET command_id='$command_id',article_id='$article_id', quantity_ordered='$quantity_ordered',unit_price='$unit_price'  WHERE detail_id = '$detail_id'";
$con->query($sql);
header("location:details.php");
 ?> 