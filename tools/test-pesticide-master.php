<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/pesticides/master_import.php';
function rejectInput(array $input,string $label):void{try{pesticideMasterInput($input);}catch(InvalidArgumentException){echo "PASS $label\n";return;}throw new Exception('FAIL '.$label);}
$input=['target'=>'pesticide','registration'=>52,'name'=>'テスト製品','dilution'=>1000,'unit'=>'ml'];
if(pesticideMasterInput($input)!==$input)throw new Exception('Input changed');echo "PASS valid input\n";
rejectInput(array_replace($input,['target'=>'users']),'arbitrary table rejected');
rejectInput(array_replace($input,['registration'=>0]),'invalid registration rejected');
rejectInput(array_replace($input,['name'=>str_repeat('薬',51)]),'long master name rejected');
rejectInput(array_replace($input,['dilution'=>-1]),'negative dilution rejected');
rejectInput(array_replace($input,['unit'=>'<script>']),'unsupported unit rejected');
