<?php
require "connecter.php";
$article_id=$_POST["article_id"];
$name=$_POST["article_name"];
$article_description=$_POST["article_description"];
$article_price=$_POST["article_price"];
$article_quantity=$_POST["article_quantity"];
$sql = "UPDATE article SET article_name='$name',article_description='$article_description', article_price='$article_price',article_quantity='$article_quantity'  WHERE article_id = '$article_id'";
$con->query($sql);
header("location:article.php");
 ?> 