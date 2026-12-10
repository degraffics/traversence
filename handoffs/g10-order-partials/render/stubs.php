<?php
class ClientOrders { const FILE_KINDS = ['contract'=>'Contract','po'=>'P.O.','label'=>'Label']; const CARRIERS = ['ups'=>'UPS','usps'=>'USPS']; }
class Shipments { static function shipped($o){return true;} static function ensureLots($p,$i){} static function mode($o){return 'multi';}
 static function destinations($p,$o){return [3=>['id'=>3,'label'=>'Ship to','text'=>'1 Main St','is_main'=>1,'est_cents'=>1200,'method'=>'UPS','name'=>'','street'=>'','city'=>'','state'=>'','zip'=>''],4=>['id'=>4,'label'=>'Store 2','text'=>'','is_main'=>0,'est_cents'=>500,'method'=>'','name'=>'A','street'=>'B','city'=>'C','state'=>'AZ','zip'=>'85001']];}
 static function lots($p,$i){return [7=>[['id'=>11,'line_id'=>7,'dest_id'=>3,'qty'=>100,'packed'=>40,'label'=>'A'],['id'=>12,'line_id'=>7,'dest_id'=>4,'qty'=>50,'packed'=>50,'label'=>'']]];}
 static function packs($p,$i){return [21=>['id'=>21,'dest_id'=>3,'cost_cents'=>1500,'box'=>'Box & <b>','weight_lb'=>'2.50','carrier'=>'ups','service'=>'Ground','tracking'=>'1Z','label_id'=>5,'items'=>[11=>40]]];}
 static function itemQty($l){return 150;} static function shippable($l){return array_values(array_filter($l, fn($x)=>$x['product']!=='shipping'));} }
$e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); $usd = fn ($c) => '$' . number_format(((int) $c) / 100, 2);
$hidden = fn ($d) => '<input type="hidden" name="do" value="' . $d . '">'; $fileLink = fn ($f, $t) => '<a href="#f' . $f['id'] . '" title="' . $t . '">' . $f['file_name'] . '</a>';
$inl = (bool) getenv("INL"); $anyEd = (bool) getenv("ED"); $editable = $anyEd; $shipOk = (bool) getenv("SHIP"); $oid = 12; $o = ['id'=>12]; $pdo = null;
$files = [0 => [['id'=>1,'kind'=>'contract','file_name'=>'c.pdf','created_at'=>'2026-12-01'],['id'=>2,'kind'=>'label','file_name'=>'l.pdf']], 7 => [['id'=>3]]];
$lines = [['id'=>7,'product'=>'custom','title'=>'Door hangers','versions'=>[1=>[],2=>[]],'proof_files'=>[1,2],'finals'=>[1]],['id'=>8,'product'=>'shipping','title'=>'Shipping: UPS','versions'=>[],'finals'=>[]]];
