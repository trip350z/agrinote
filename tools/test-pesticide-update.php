<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/pesticides/update.php';
function check(bool $ok,string $label):void{if(!$ok)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
$links=pesticideSourceLinks('<a href="datacsv/R0811180.zip">0</a><a href="datacsv/R0811181.zip">1</a><a href="datacsv/R0811182.zip">2</a>');
check($links['version']==='R081118'&&count($links['urls'])===3,'three matching official archives selected');
try{pesticideSourceLinks('<a href="https://example.com/ddata/datacsv/R0811180.zip">a</a>');throw new Exception('FAIL invalid host');}catch(RuntimeException){echo "PASS unofficial host rejected\n";}
try{pesticideSourceLinks('<a href="datacsv/R0811180.zip">0</a><a href="datacsv/R0811191.zip">1</a><a href="datacsv/R0811182.zip">2</a>');throw new Exception('FAIL mixed versions');}catch(RuntimeException){echo "PASS mixed archive versions rejected\n";}
if(!class_exists('ZipArchive')||!class_exists('Normalizer')){echo "CSV tests need PHP zip and intl extensions\n";exit(0);}
$dir=sys_get_temp_dir().'/pesticide-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
    $headers=['登録番号','農薬の種類','農薬の名称'];$data=implode(',',$headers)."\r\n52,種類,テスト農薬\r\n";
    $zip=new ZipArchive();$zip->open($dir.'/R0811180.zip',ZipArchive::CREATE);$zip->addFromString('R0811180.csv',mb_convert_encoding($data,'SJIS-win','UTF-8'));$zip->close();
    $ids=[];$id=1;$out=pesticidePrepareCsv($dir.'/R0811180.zip',$dir.'/product.jsonl',$headers,$ids,$id);
    $row=json_decode(trim(file_get_contents($dir.'/product.jsonl')),true,32,JSON_THROW_ON_ERROR);
    check($out['count']===1&&isset($ids[52])&&$row[3]==='テスト農薬','CP932 product parsed and normalized');
    $headers=['登録番号','用途','農薬の名称','作物名','適用病害虫雑草名'];
    $zip=new ZipArchive();$zip->open($dir.'/R0811181.zip',ZipArchive::CREATE);$zip->addFromString('R0811181.csv',mb_convert_encoding(implode(',',$headers)."\r\n99,殺虫,テスト,きゅうり,アブラムシ\r\n",'SJIS-win','UTF-8'));$zip->close();
    try{pesticidePrepareCsv($dir.'/R0811181.zip',$dir.'/application.jsonl',$headers,$ids,$id);throw new Exception('FAIL orphan registration');}catch(RuntimeException){echo "PASS orphan application registration rejected\n";}
}finally{foreach(glob($dir.'/*')as$file)unlink($file);rmdir($dir);}
