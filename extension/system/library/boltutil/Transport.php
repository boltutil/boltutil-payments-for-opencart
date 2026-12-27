<?php
namespace BoltUtil\OpenCart;

interface Transport
{
    /** @return array{status:int,body:string} */
    public function send(string $method, string $target, array $headers, string $body): array;
}
