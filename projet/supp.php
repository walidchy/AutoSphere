<?php
require "connecter.php";
$v=$_GET["client_id"];
$sql="DELETE FROM Client WHERE client_id= $v";
$con->query($sql);
header("location:client.php");
?>