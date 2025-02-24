<?php
require "connecter.php";
if (isset($_POST["btn"])) {
    $nom = $_POST['name'];
    $email = $_POST['email'];
    $text = $_POST['text'];
    $sql = "INSERT INTO contact_messages (name, email, message) VALUES ('$nom', '$email', '$text')";
    $con->query($sql);
    echo "<script>alert('merci pour contacter nous');</script>";
}
?>