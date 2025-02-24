<?php
$host="localhost";
$dbname ="gestion_de_projet";
$user="root";
$pwd="";
try {
    $con = new PDO("mysql:host=$host;dbname=$dbname", $user, $pwd);
} catch(PDOException $e) {
    die("Connection failed: ". $e->getMessage());
}
?>