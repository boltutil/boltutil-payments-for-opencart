<?php
declare(strict_types=1);
require $argv[1].'/autoload.php';
$root=dirname(__DIR__).'/extension';
$t=new Twig\Environment(new Twig\Loader\FilesystemLoader($root),['autoescape'=>false]);
$base=['assets'=>'https://example.test/extension/boltutil/catalog/view/stylesheet/boltutil/','action'=>'https://example.test/select','back'=>'https://example.test/checkout','status_link'=>'https://example.test/status','amount'=>'1.00','order_id'=>1,'groups'=>[],'fixed'=>null,'review'=>false,'applied'=>false,'error'=>'','csrf'=>'TEST_ONLY'];
$labels=['TRC20'=>'TRON (TRC20)','ERC20'=>'Ethereum (ERC20)','BEP20'=>'BNB Smart Chain (BEP20)','POLYGON'=>'Polygon PoS','SOLANA'=>'Solana','BASE'=>'Base'];
$files=['TRC20'=>'tron.png','ERC20'=>'ethereum.png','BEP20'=>'bnb-chain.svg','POLYGON'=>'polygon.svg','SOLANA'=>'solana.png','BASE'=>'base.svg'];
foreach(['USDT','USDC'] as $token)foreach($labels as $net=>$label){
 if($token==='USDC'&&$net==='TRC20')continue;
 $route=['key'=>$token.':'.$net,'token'=>$token,'network'=>$net,'asset'=>$token,'network_label'=>$label,'chain_icon'=>$files[$net],'token_icon'=>strtolower($token).'.svg'];
 $base['groups'][$token][]=$route;
 if(!is_file($root.'/catalog/view/stylesheet/boltutil/chains/'.$route['chain_icon'])||!is_file($root.'/catalog/view/stylesheet/boltutil/tokens/'.$route['token_icon']))throw new RuntimeException('Missing icon');
}
$view='catalog/view/template/payment/boltutil_selection.twig';
// Twig correctly escapes HTML attribute punctuation; compare decoded markup
// so the fixture verifies values that the browser will actually submit.
$html=html_entity_decode($t->render($view,$base), ENT_QUOTES | ENT_HTML5, 'UTF-8');
if(substr_count($html,'name="route_code"')!==11||substr_count($html,'type="radio"')!==11||str_contains($html,'USDC:TRC20')||!str_contains($html,'data-asset-switch')||!str_contains($html,'1.00'))throw new RuntimeException('Route selector fixture failed');
foreach($base['groups'] as $routes)foreach($routes as $route){
 if(substr_count($html,'name="route_code" value="'.$route['key'].'"')!==1)throw new RuntimeException('Missing or duplicate route: '.$route['key']);
}
echo "PASS standalone selection: 11 distinct routes, correct USDT / USDC grouping, icons, amount, no invalid combination\n";
$locked=$base;$locked['groups']=[];$locked['fixed']=$base['groups']['USDT'][1];$html=html_entity_decode($t->render($view,$locked), ENT_QUOTES | ENT_HTML5, 'UTF-8');
if(str_contains($html,'type="radio"')||!str_contains($html,'Continue existing payment')||!str_contains($html,'name="route_code" value="USDT:ERC20"')||!str_contains($html,'change-hint'))throw new RuntimeException('Locked route fixture failed');
echo "PASS active order fixed route, amber warning, no alternate radio choices\n";
$review=$base;$review['groups']=[];$review['review']=true;$html=$t->render($view,$review);
if(str_contains($html,'name="route_code"')||!str_contains($html,'manual review'))throw new RuntimeException('Review fixture failed');
echo "PASS unresolved order cannot initiate another payment\n";
$entry=$t->render('catalog/view/template/payment/boltutil.twig',['selection'=>'https://example.test/select','assets'=>'https://example.test/assets/']);
if(!str_contains($entry,'Choose token &amp; network')||str_contains($entry,'route_code')||!str_contains($entry,'tokens/usdt.svg')||!str_contains($entry,'tokens/usdc.svg')||!str_contains($entry,'bu-entry-button')||str_contains($entry,'<form'))throw new RuntimeException('Entry fixture failed');
echo "PASS native checkout links to standalone selector rather than creating a payment\n";
$status='catalog/view/template/payment/boltutil_received.twig';
$html=html_entity_decode($t->render($status,['assets'=>'https://example.test/assets/','refresh'=>'https://example.test/status','orders'=>'','home'=>'https://example.test/']),ENT_QUOTES|ENT_HTML5,'UTF-8');
if(!str_contains($html,'boltutil-mark.png')||!str_contains($html,'Waiting for payment confirmation')||!str_contains($html,'Do not pay again')||!str_contains($html,'href="https://example.test/status"')||str_contains($html,'View orders')||str_contains($html,'<form'))throw new RuntimeException('Pending status guest render failed');
$html=$t->render($status,['assets'=>'https://example.test/assets/','refresh'=>'https://example.test/status','orders'=>'https://example.test/orders','home'=>'https://example.test/']);
if(!str_contains($html,'View orders'))throw new RuntimeException('Registered user orders link missing');
echo "PASS status page: verified-only wording, refresh link, guest and registered navigation\n";
$html=$t->render($status,['assets'=>'https://example.test/assets/','unavailable'=>true,'contact'=>'https://example.test/contact','refresh'=>'https://example.test/status','orders'=>'','home'=>'https://example.test/']);
if(!str_contains($html,'Unable to retrieve payment status')||!str_contains($html,'Contact store')||str_contains($html,'Waiting for payment confirmation')||str_contains($html,'Refresh status'))throw new RuntimeException('Missing session incorrectly promises confirmation');
echo "PASS missing or invalid return proof cannot display misleading pending receipt\n";
$html=$t->render('catalog/view/template/payment/boltutil_success.twig',['assets'=>'https://example.test/assets/','home'=>'https://example.test/','contact'=>'https://example.test/contact','orders'=>'','receipt'=>['order_id'=>12,'amount'=>'10.003','token'=>'USDC','network'=>'Polygon PoS']]);
if(!str_contains($html,'Payment confirmed')||!str_contains($html,'#12')||!str_contains($html,'10.003 USDC')||!str_contains($html,'Polygon PoS')||str_contains($html,'DEMO')||str_contains($html,'View orders'))throw new RuntimeException('Verified success render failed');
echo "PASS receipt status template: real fixture values and guest navigation\n";
