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
        // Ne jamais renvoyer le message au navigateur (il peut contenir l'hôte ou l'utilisateur de la base)
        error_log('connect() : ' . $e->getMessage());
        http_response_code(500);
        exit;
    }
    if (!$bdd) {
        echo 'Echec de la connexion avec la base de données';
        die;
    }
    return $bdd;
}

/**
 * Échec d'une requête SQL : on journalise côté serveur et on répond 500 sans aucun détail.
 * $statement : l'objet PDOStatement (ou false si prepare() a échoué), $bdd : la connexion.
 */
function sqlFail($bdd, $statement = null) {
    $info = ($statement instanceof PDOStatement) ? $statement->errorInfo() : $bdd->errorInfo();
    error_log('Erreur SQL : ' . json_encode($info));
    http_response_code(500);
    exit;
}
