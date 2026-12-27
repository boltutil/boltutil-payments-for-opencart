<?php
// Test the actual native Twig renderer using synthetic configuration only.
declare(strict_types=1);
require $argv[1].'/autoload.php';
$root=dirname(__DIR__).'/extension';
require $root.'/system/library/boltutil/Settings.php';
require $root.'/system/library/boltutil/Config.php';
$routes=\BoltUtil\OpenCart\Config::choices();
$enabled=['USDT:ERC20','USDC:ERC20'];
$t=new Twig\Environment(new Twig\Loader\FilesystemLoader($root),['autoescape'=>false]);
$html=html_entity_decode($t->render('admin/view/template/payment/boltutil.twig',[
 'routes'=>$routes,'selected'=>$enabled,'assets'=>'https://example.test/assets/','configured'=>true,'base_currency'=>'USD'
]),ENT_QUOTES|ENT_HTML5,'UTF-8');
preg_match_all('~<section class="bu-asset-group" aria-labelledby="bu-group-(usdt|usdc)">(.*?)</section>~s',$html,$groups,PREG_SET_ORDER);
if(count($groups)!==2||$groups[0][1]!=='usdt'||$groups[1][1]!=='usdc')throw new RuntimeException('Incorrect asset grouping');
$all=[];$actualEnabled=[];$ids=[];
foreach($groups as $group){
 preg_match_all('~<input class="form-check-input" id="([^"]+)" type="checkbox" name="payment_boltutil_routes\[\]" value="([^"]+)"( checked)?>~',$group[2],$matches,PREG_SET_ORDER);
 $expected=array_values(array_filter(array_keys($routes),fn($v)=>str_starts_with($v,strtoupper($group[1]).':')));
 if(array_column($matches,2)!==$expected)throw new RuntimeException('Missing, duplicated or misplaced '.strtoupper($group[1]).' route');
 foreach($matches as $m){
  $all[]=$m[2];$ids[]=$m[1];
  if(isset($m[3]))$actualEnabled[]=$m[2];
  if(substr_count($group[2],'for="'.$m[1].'"')!==1)throw new RuntimeException('Switch label mismatch');
 }
 echo 'PASS '.strtoupper($group[1]).': '.count($matches)." ordered routes\n";
}
if(count($all)!==11||count(array_unique($ids))!==11||$actualEnabled!==$enabled)throw new RuntimeException('Switch state or identity changed');
echo "PASS all 11 routes, unique labels, existing ERC20 selection preserved\n";
// Advanced settings remain in the form even when folded.
$admin='admin/view/template/payment/boltutil.twig';
$data=['routes'=>$routes,'selected'=>$enabled,'assets'=>'https://example.test/assets/','configured'=>true,'base_currency'=>'USD',
 'pending'=>17,'paid'=>5,'pending_choices'=>[['order_status_id'=>17,'name'=>'Awaiting payment']],
 'paid_choices'=>[['order_status_id'=>5,'name'=>'Complete']],'enabled'=>1,'sort_order'=>8];
$html=html_entity_decode($t->render($admin,$data),ENT_QUOTES|ENT_HTML5,'UTF-8');
if(!preg_match('~<details class="bu-advanced">(.*?)</details>~s',$html,$advanced))throw new RuntimeException('Configured advanced panel must start folded');
foreach(['payment_boltutil_pending_status_id','payment_boltutil_paid_status_id','payment_boltutil_sort_order'] as $field)
 if(substr_count($html,'name="'.$field.'"')!==1||!str_contains($advanced[1],'name="'.$field.'"'))throw new RuntimeException('Missing advanced input: '.$field);
if(str_contains($advanced[1],'name="payment_boltutil_status"')||!str_contains($html,'name="payment_boltutil_status"')||
 !str_contains($advanced[1],'<option value="17" selected>')||!str_contains($advanced[1],'<option value="5" selected>')||
 !str_contains($advanced[1],'name="payment_boltutil_sort_order" value="8"'))throw new RuntimeException('Settings state changed');
$data['pending']=0;$html=$t->render($admin,$data);
if(!str_contains($html,'<details class="bu-advanced" open>'))throw new RuntimeException('Incomplete configuration must reveal advance settings');
echo "PASS advanced settings collapse when valid, expand on incomplete configuration, preserve all form values\n";
