<?php
require "connecter.php";
if (isset($_POST["btn"])) {
    $command_id = $_POST['command_id'];
    $client_id = $_POST['client_id'];
    $command_date = $_POST['command_date'];
    $total_price = $_POST['total_price'];
    $sql = "INSERT INTO command (command_id, client_id, command_date, total_price) VALUES ('$command_id', '$client_id', '$command_date', '$total_price')";
    $con->query($sql);
    header("location:command.php");
}
?>