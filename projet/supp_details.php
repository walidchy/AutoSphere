<?php
require "connecter.php";
$v=$_GET["detail_id"];
$sql="DELETE FROM details WHERE detail_id= $v";
$con->query($sql);
header("location:details.php");
?>