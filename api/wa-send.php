<?php
define('BASE_PATH',dirname(__DIR__));
foreach (['config','db','auth','helpers','messaging'] as $file) require_once BASE_PATH."/includes/$file.php";
requireRole(['admin','kasir']);
if ($_SERVER['REQUEST_METHOD']!=='POST') jsonError('Gunakan POST.',405);
$data=json_decode(file_get_contents('php://input'),true)??$_POST;
$raw=trim($data['phone']??'');
$phone=preg_match('/^[1-9][0-9]{8,14}$/D',$raw)?$raw:customerPhone($raw);
$media=trim($data['media_path']??'')?:null;
if ($media) {
    $file=realpath(BASE_PATH.'/'.$media);
    $root=realpath(BASE_PATH.'/uploads');
    if (!$root || !$file || !str_starts_with($file,$root.DIRECTORY_SEPARATOR) || !is_file($file)
        || filesize($file)>16*1024*1024 || !in_array(mime_content_type($file),['image/jpeg','image/png','image/webp','application/pdf'],true)) {
        jsonError('Lampiran tidak valid.',422);
    }
}
Messaging::submit($data['request_id']??generate_uuid(),$phone,trim($data['message']??''),'manual',null,$media);
