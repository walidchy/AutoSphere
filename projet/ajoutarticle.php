<?php
require "connecter.php";
if (isset($_POST["btnArticle"])) {
    $article_id = $_POST['article_id'];
    $article_name = $_POST['article_name'];
    $article_description = $_POST['article_description'];
    $article_price = $_POST['article_price'];
    $article_quantity = $_POST['article_quantity'];
    $sql = "INSERT INTO article (article_id, article_name, article_description, article_price, article_quantity) VALUES ('$article_id', '$article_name', '$article_description', '$article_price', '$article_quantity')";
    $con->query($sql);
    header("location:article.php");
    
}
?>