<?php
require "connecter.php";
$v=$_GET["command_id"];
$sql="select * from command";
$res=$con->query($sql);
$value=$res->fetch();
?>
<html>
    <head>
        <title>store</title>
        <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="bootstrap.min.css">
    <style>
           h1{
        text-decoration: underline;
      }
    </style>
        </head>
        <h1>modifer votre information :</h1>
<form action="modif_command2.php" method="post">
        <input type="text" name="command_id"  class="form-control" value="<?php echo $value["command_id"]?> ">
        <input type="text" name="client_id" class="form-control" value="<?php echo $value["client_id"]?> ">
        <input type="text" name="command_date" class="form-control" value="<?php echo $value["command_date"]?> ">
        <input type="text" name="total_price" class="form-control"  value="<?php echo $value["total_price"]?> ">
        <input type="submit" class="btn btn-primary" value="modifier">
</form>