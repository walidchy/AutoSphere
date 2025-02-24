<?php
require "connecter.php";
$v=$_GET["detail_id"];
$sql="select * from details";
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
<form action="modify_detail2.php" method="post">
        <input type="text" name="detail_id"  class="form-control" value="<?php echo $value["detail_id"]?> ">
        <input type="text" name="command_id" class="form-control" value="<?php echo $value["command_id"]?> ">
        <input type="text" name="article_id" class="form-control" value="<?php echo $value["article_id"]?> ">
        <input type="text" name="quantity_ordered" class="form-control"  value="<?php echo $value["quantity_ordered"]?> ">
        <input type="text" name="unit_price" class="form-control"  value="<?php echo $value["unit_price"]?> ">
        <input type="submit" class="btn btn-primary" value="modifier">
</form>