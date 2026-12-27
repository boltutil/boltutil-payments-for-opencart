<?php
namespace BoltUtil\OpenCart;

final class NativeStore implements Store
{
    private string $table;
    public function __construct(private object $db,private string $prefix,private string $database)
    {
        if (!preg_match('/^[A-Za-z0-9_]*$/D',$prefix)) throw new Failure('invalid_table_prefix',500);
        $this->table=$prefix.'boltutil_payment';
    }
    private function q($v): string {return $v===null?'NULL':"'".$this->db->escape((string)$v)."'";}
    public function install(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `".$this->table."` (
          order_id INT UNSIGNED NOT NULL PRIMARY KEY, store_id INT UNSIGNED NOT NULL,
          customer_id INT UNSIGNED NOT NULL, external_id VARCHAR(64) NOT NULL UNIQUE,
          key_hash CHAR(64) NOT NULL, invoice_amount DECIMAL(18,6) NOT NULL,
          token VARCHAR(8) NOT NULL, network VARCHAR(16) NOT NULL,
          pending_id INT UNSIGNED NOT NULL, paid_id INT UNSIGNED NOT NULL,
          request_json TEXT NOT NULL, payment_id CHAR(32) NULL UNIQUE,
          payable_amount DECIMAL(18,6) NULL, state VARCHAR(24) NOT NULL DEFAULT 'RESERVED',
          remote_status VARCHAR(24) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    public function locked(int $order,callable $work): mixed
    {
        $name='boltutil:'.substr(hash('sha256',$this->database.':'.$this->prefix.':'.$order),0,48);
        $r=$this->db->query('SELECT GET_LOCK('.$this->q($name).', 5) AS acquired')->row;
        if ((int)($r['acquired']??0)!==1) throw new Failure('order_busy',503);
        try { return $work(); } finally {
            $this->db->query('SELECT RELEASE_LOCK('.$this->q($name).')');
        }
    }
    private function one(string $where): ?array
    {
        $r=$this->db->query("SELECT * FROM `".$this->table."` WHERE ".$where)->row;
        return $r?:null;
    }
    public function byOrder(int $order):?array{return $this->one('order_id='.(int)$order);}
    public function byExternal(string $external):?array{return $this->one('external_id='.$this->q($external));}
    public function reserve(array $intent): void
    {
        $fields=['order_id','store_id','customer_id','external_id','key_hash','invoice_amount','token','network','pending_id','paid_id','request_json'];
        $values=array_map(fn($name)=>$this->q($intent[$name]),$fields);
        $this->db->query("INSERT INTO `".$this->table."` (".implode(',',$fields).",created_at,updated_at) VALUES (".implode(',',$values).",UTC_TIMESTAMP(),UTC_TIMESTAMP())");
    }
    public function bind(array $a,array $p):void
    {
        $this->db->query("UPDATE `".$this->table."` SET payment_id=".$this->q($p['payment_id']).",payable_amount=".$this->q($p['payable_amount']).",remote_status=".$this->q($p['remote_status']).",updated_at=UTC_TIMESTAMP() WHERE order_id=".(int)$a['order_id']." AND external_id=".$this->q($a['external_id'])." AND (payment_id IS NULL OR payment_id=".$this->q($p['payment_id']).")");
        $r=$this->byOrder((int)$a['order_id']);
        if (!$r||$r['payment_id']!==$p['payment_id']||!Decimal::equal($r['payable_amount'],$p['payable_amount']))throw new Failure('binding_failed',503);
    }
    public function state(array $a,string $from,string $to):void
    {
        $this->db->query("UPDATE `".$this->table."` SET state=".$this->q($to).",updated_at=UTC_TIMESTAMP() WHERE order_id=".(int)$a['order_id']." AND external_id=".$this->q($a['external_id'])." AND state=".$this->q($from));
        if (($this->byOrder((int)$a['order_id'])['state']??null)!==$to) throw new Failure('state_conflict',409);
    }
    public function recent():array
    {
        return $this->db->query("SELECT order_id,token,network,state,remote_status,updated_at FROM `".$this->table."` WHERE store_id=0 ORDER BY updated_at DESC LIMIT 15")->rows;
    }
}
