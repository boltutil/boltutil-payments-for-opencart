<?php
foreach(['Failure','Decimal','Settings','Transport','CurlTransport','Api','Event','Vault','Config','Store','Orders','NativeStore','NativeOrders','Service','Receipt'] as $class) {
    require_once __DIR__.'/'.$class.'.php';
}
