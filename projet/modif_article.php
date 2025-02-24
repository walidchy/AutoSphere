<?php
require "connecter.php";
$v=$_GET["article_id"];
$sql="select * from article";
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
<form action="modif_article2.php" method="post">
        <input type="text" name="article_id"  class="form-control" value="<?php echo $value["article_id"]?> ">
        <input type="text" name="article_name" class="form-control" value="<?php echo $value["article_name"]?> ">
        <input type="text" name="article_description" class="form-control" value="<?php echo $value["article_description"]?> ">
        <input type="text" name="article_price" class="form-control"  value="<?php echo $value["article_price"]?> ">
        <input type="text" name="article_quantity" class="form-control"  value="<?php echo $value["article_quantity"]?> ">
        <input type="submit" class="btn btn-primary" value="modifier">
</form>