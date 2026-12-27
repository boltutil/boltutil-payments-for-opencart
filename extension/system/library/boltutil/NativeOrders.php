<?php
namespace BoltUtil\OpenCart;
final class NativeOrders implements Orders
{
    public function __construct(private object $model, private object $db,private string $prefix) {}
    public function get(int $id):array {return $this->model->getOrder($id);}
    public function setStatus(int $id,int $status,string $marker):void
    {
        // Use standard OpenCart order history and fulfillment hooks. Do not bypass fraud rules.
        $this->model->addHistory($id,$status,$marker,false,false);
    }
    public function hasReceipt(int $id,int $status,string $marker):bool
    {
        $r=$this->db->query("SELECT order_history_id FROM `".$this->prefix."order_history` WHERE order_id=".(int)$id." AND order_status_id=".(int)$status." AND comment='".$this->db->escape($marker)."' LIMIT 1");
        return $r->num_rows>0;
    }
}
