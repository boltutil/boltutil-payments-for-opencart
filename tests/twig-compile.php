<?php
// Use the actual OpenCart distribution's Twig dependency; do not fetch extra packages.
declare(strict_types=1);
$vendor=$argv[1]??'';
if (!is_file($vendor.'/autoload.php')) { fwrite(STDERR,"Usage: php tests/twig-compile.php /path/to/opencart/vendor\n");exit(1); }
require $vendor.'/autoload.php';
$root=dirname(__DIR__).'/extension';
$twig=new Twig\Environment(new Twig\Loader\FilesystemLoader($root),['autoescape'=>false]);
$n=0;
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file){
 if($file->getExtension()!=='twig')continue;
 $name=substr($file->getPathname(),strlen($root)+1);
 $twig->compileSource(new Twig\Source(file_get_contents($file->getPathname()),$name));
 echo "PASS $name\n";$n++;
}
if($n!==5) exit(1);
echo "All $n OpenCart Twig templates compile.\n";
