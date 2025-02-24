<?php
require "connecter.php";
if (isset($_POST["btnDetail"])) {
    $detail_id = $_POST['detail_id'];
    $command_id = $_POST['command_id'];
    $article_id = $_POST['article_id'];
    $quantity_ordered = $_POST['quantity_ordered'];
    $unit_price = $_POST['unit_price'];
    $sql = "INSERT INTO details (detail_id, command_id, article_id, quantity_ordered, unit_price) VALUES ('$detail_id', '$command_id', '$article_id', '$quantity_ordered', '$unit_price')";
    $con->query($sql);
    header("location:details.php");
}
?>