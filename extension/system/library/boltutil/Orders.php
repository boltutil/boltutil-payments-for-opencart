<?php
namespace BoltUtil\OpenCart;
interface Orders
{
    public function get(int $id): array;
    public function setStatus(int $id,int $status,string $marker): void;
    public function hasReceipt(int $id,int $status,string $marker): bool;
}
