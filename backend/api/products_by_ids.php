<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
header('Content-Type: application/json');
$ids = array_filter(explode(',', $_GET['ids']??''));
$ids = array_slice(array_map('trim',$ids),0,24);
if(empty($ids)){echo json_encode(['products'=>[]]);exit;}
$db = getDB();
$ph = implode(',',array_fill(0,count($ids),'?'));
$stmt = $db->prepare("SELECT id,title,title_ht,title_en,title_fr,price,images,COALESCE(avg_rating,rating,0) AS rating FROM products WHERE id IN ($ph) AND is_active=1 LIMIT 24");
$stmt->execute($ids);
$lang = $_GET['lang']??'ht';
$out  = [];
foreach($stmt->fetchAll() as $p){
    $t  = match($lang){'en'=>$p['title_en'],'fr'=>$p['title_fr'],default=>$p['title_ht']}?:$p['title'];
    $im = json_decode($p['images']??'[]',true);
    $th = !empty($im[0])?(str_starts_with($im[0],'http')?$im[0]:SITE_URL.'/uploads/'.$im[0]):'';
    $out[]=['id'=>$p['id'],'title'=>$t,'price'=>formatPrice($p['price']),'rating'=>round($p['rating'],1),'thumb'=>$th];
}
echo json_encode(['products'=>$out]);
