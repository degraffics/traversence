<?php require 'TeamVet.php';
class P extends PDO { function __construct(){} function prepare($q, $o=[]): PDOStatement|false { return new S($q); } }
class S extends PDOStatement { function __construct(public $q){} function execute($a=null): bool { $GLOBALS['k']=$a[0]??''; return true; } function fetch($m=0,$c=0,$o=0): mixed { return $GLOBALS['k']==='vet:ok' ? ['v'=>'{"ok":1}','who'=>'','at'=>'','tz'=>''] : false; } }
echo TeamVet::runAll(new P), "\n";
TeamRunner::$busy = true;
