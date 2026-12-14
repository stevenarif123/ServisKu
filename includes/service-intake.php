<?php
declare(strict_types=1);

final class ServiceIntake
{
    public static function key(mixed $draft): string
    {
        if (!is_string($draft) || !preg_match('/^[a-f0-9]{32}$/D',$draft)) {
            throw new DomainException('Identitas draf tidak valid. Buka ulang formulir.');
        }
        return currentUser()['id'].'_'.$draft;
    }

    public static function signature(string $draft, mixed $input): string
    {
        $key=self::key($draft);
        $prefix='data:image/png;base64,';
        if (!is_string($input) || !str_starts_with($input,$prefix) || strlen($input)>2000000) {
            throw new DomainException('Format tanda tangan tidak valid.');
        }
        $bytes=base64_decode(substr($input,strlen($prefix)),true);
        $info=$bytes ? @getimagesizefromstring($bytes) : false;
        if (!$info || $info[2]!==IMAGETYPE_PNG || $info[0]*$info[1]>2000000 || !function_exists('imagecreatefromstring')) {
            throw new DomainException('Gambar tanda tangan tidak valid atau ekstensi GD belum tersedia.');
        }
        $image=@imagecreatefromstring($bytes);
        if (!$image) throw new DomainException('Gambar tanda tangan rusak.');
        $inks=0;
        $blank=0;
        for ($y=0;$y<$info[1] && ($inks<20 || $blank<20);$y++) {
            for ($x=0;$x<$info[0];$x++) {
                $rgba=imagecolorsforindex($image,imagecolorat($image,$x,$y));
                if ($rgba['alpha']<95 && $rgba['red']+$rgba['green']+$rgba['blue']<600) $inks++;
                else $blank++;
            }
        }
        if ($inks<20 || $blank<20) throw new DomainException('Tanda tangan kosong atau tidak terbaca. Tanda tangani ulang.');
        $dir=UPLOAD_PATH.'/signatures';
        if (!is_dir($dir) && !@mkdir($dir,0755,true) && !is_dir($dir)) throw new DomainException('Folder tanda tangan belum tersedia.');
        $path='uploads/signatures/sig_'.$key.'_'.bin2hex(random_bytes(16)).'.png';
        imagesavealpha($image,true);
        if (!@imagepng($image,BASE_PATH.'/'.$path) || !@getimagesize(BASE_PATH.'/'.$path)) {
            throw new DomainException('Tanda tangan gagal disimpan. Coba lagi.');
        }
        return $path;
    }

    public static function validate(array $data): array
    {
        $key=self::key($data['draft_id'] ?? null);
        $terms=get_setting('tc_text','Syarat dan Ketentuan berlaku.');
        $hash=hash('sha256',$terms);
        if (!trim($terms) || ($data['terms_version'] ?? null)!==$hash || !in_array($data['tc_agreed'] ?? null,[true,1],true)) {
            throw new DomainException('Persetujuan belum lengkap atau syarat telah berubah. Muat ulang dan mintakan persetujuan baru.');
        }
        $sig=$data['signature'] ?? null;
        if (!is_string($sig) || !preg_match("~^uploads/signatures/sig_{$key}_[a-f0-9]{32}[.]png$~D",$sig)
            || !@getimagesize(BASE_PATH.'/'.$sig)) throw new DomainException('Tanda tangan draf belum tersedia.');
        $photos=$data['photos'] ?? [];
        if (!is_array($photos) || !array_is_list($photos)) throw new DomainException('Daftar foto tidak valid.');
        foreach ($photos as $path) {
            if (!is_string($path) || !preg_match("~^uploads/photos/draft_{$key}/img_[a-f0-9]{32}[.](jpg|png|webp)$~D",$path)
                || !@getimagesize(BASE_PATH.'/'.$path)) throw new DomainException('Foto draf tidak ditemukan. Unggah ulang foto.');
        }
        $checklist=$data['checklist'] ?? [];
        if (!is_array($checklist) || !$checklist || array_is_list($checklist)) throw new DomainException('Isi daftar kondisi awal perangkat.');
        $required=array_column(db_query('SELECT item_name FROM checklist_templates WHERE device_type=? AND is_active=1',
            [trim($data['device_type'])]),'item_name');
        if (array_diff($required,array_keys($checklist))) throw new DomainException('Lengkapi seluruh kondisi awal perangkat.');
        foreach ($checklist as $name=>$condition) {
            if (!is_string($name) || !trim($name) || !in_array($condition,['baik','rusak','tidak_ada'],true)) {
                throw new DomainException('Kondisi perangkat tidak valid.');
            }
        }
        return ['terms'=>$terms,'terms_version'=>$hash,'photos'=>json_encode($photos,JSON_THROW_ON_ERROR)];
    }
}
