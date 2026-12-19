<?php
require 'config.php';
function connect(){
        global $dbHost, $dbName, $dbUsername, $dbPassword;
    try
    {
        $bdd = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8", $dbUsername, $dbPassword);
        // PHP 8 : garder le comportement de PHP 7.4 (valeurs en texte, erreurs SQL silencieuses)
        $bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $bdd->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
    }
    catch (Exception $e)
    {
        die('Erreur : ' . $e->getMessage());
    }
    if (!$bdd) {
        echo 'Echec de la connexion avec la base de données';
        die;
    }
    return $bdd;
}