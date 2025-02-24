<?php
require "connecter.php";
$v=$_GET["command_id"];
$sql="DELETE FROM command WHERE command_id= $v";
$con->query($sql);
header("location:command.php");
?>