<?php final class TeamRoster { public static function all($p){return [
 ['slug'=>'founder','name'=>'F','kind'=>'founder','status'=>'active'],
 ['slug'=>'adv','name'=>'Adv','kind'=>'advocate','status'=>'active'],
 ['slug'=>'ok','name'=>'Ok','kind'=>'manager','status'=>'active'],
 ['slug'=>'busy','name'=>'Busy','kind'=>'manager','status'=>'active']];}
 public static function steps($s){return ['gate'];} }
