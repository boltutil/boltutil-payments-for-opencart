<?php
namespace BoltUtil\OpenCart;
interface Store
{
    public function locked(int $order,callable $work): mixed;
    public function byOrder(int $order): ?array;
    public function byExternal(string $external): ?array;
    public function reserve(array $intent): void;
    public function bind(array $intent,array $remote): void;
    public function state(array $intent,string $from,string $to): void;
}
