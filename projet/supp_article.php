<?php
require "connecter.php";
$v=$_GET["article_id"];
$sql="DELETE FROM article WHERE article_id= $v";
$con->query($sql);
header("location:article.php");
?>