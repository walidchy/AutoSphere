<?php
require "connecter.php";
$v=$_GET["client_id"];
$sql="select * from client";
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
<form action="modif2.php" method="post">
        <input type="text" name="client_id"  class="form-control" value="<?php echo $value["client_id"]?> ">
        <input type="text" name="client_name" class="form-control" value="<?php echo $value["client_name"]?> ">
        <input type="text" name="client_address" class="form-control" value="<?php echo $value["client_address"]?> ">
        <input type="text" name="client_phone" class="form-control"  value="<?php echo $value["client_phone"]?> ">
        <input type="text" name="client_email" class="form-control"  value="<?php echo $value["client_email"]?> ">
        <input type="submit" class="btn btn-primary" value="modifier">
</form>