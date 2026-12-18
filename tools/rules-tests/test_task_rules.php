<?php
$app = getenv('TV_APP') ?: '/tmp/ov/app';   // the live mirror's app/ with this release laid over it
require $app . '/lib/TaskCall.php';
function eq($a,$b,$m){echo ($a===$b?'ok ':'FAIL ').$m."\n"; if($a!==$b) exit(1);}
$k='apply';
eq(TaskCall::briefRules($k)===array_values(array_filter(TaskCall::RULES,fn($x)=>in_array('*',$x[3])||in_array($k,$x[3]))), true, 'fallback = const');
TaskCall::$rulesFile=$app . '/data/rules.json';
$r=TaskCall::briefRules('apply'); eq(count($r), count(array_filter(TaskCall::RULES,fn($x)=>in_array('*',$x[3])||in_array('apply',$x[3]))), 'json scoped apply');
$ids=array_column(TaskCall::briefRules('mockup'),0); eq(in_array('R11',$ids), false, 'R11 not in mockup'); eq(in_array('0180 §8',$ids), true, 'design in mockup');
file_put_contents(sys_get_temp_dir() . '/bad-rules.json','{nope'); TaskCall::$rulesFile=sys_get_temp_dir() . '/bad-rules.json'; eq(count(TaskCall::briefRules('apply'))>0, true, 'bad json falls back');
TaskCall::$rulesFile=sys_get_temp_dir() . '/none-rules.json'; eq(count(TaskCall::briefRules('apply'))>0, true, 'missing falls back');
