<?php
define('BASE_PATH',dirname(__DIR__));
foreach (['config','db','auth','helpers','messaging'] as $file) require_once BASE_PATH."/includes/$file.php";
requireRole(['admin','kasir']);
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $data=json_decode(file_get_contents('php://input'),true)??$_POST;
        Messaging::read(Messaging::address($data['chatId']??''),$data['ids']??[]);
        jsonSuccess([]);
    }
    jsonSuccess(Messaging::history(Messaging::address($_GET['chatId']??''),(int)($_GET['before']??0)));
} catch (DomainException $e) { jsonError($e->getMessage(),422); }
