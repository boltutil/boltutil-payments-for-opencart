<?php
namespace BoltUtil\OpenCart;

/** AES-GCM encrypted values in OpenCart settings; key outside the public docroot. */
final class Vault
{
    public function __construct(private string $path) {}
    public function install(): void
    {
        if (is_file($this->path)) { $this->key(); return; }
        $old=umask(0077);
        try {
            $h=fopen($this->path,'x+b');
            if ($h===false) { throw new Failure('key_file_unavailable',503); }
            try {
                if (fwrite($h,random_bytes(32))!==32 || !fflush($h)) { throw new Failure('key_file_unavailable',503); }
            } finally { fclose($h); }
            chmod($this->path,0600);
        } finally { umask($old); }
    }
    private function key(): string
    {
        clearstatcache(true,$this->path);
        if (!is_file($this->path) || is_link($this->path) || (fileperms($this->path)&0077)!==0) {
            throw new Failure('credential_key_unavailable',503);
        }
        $key=file_get_contents($this->path);
        if (!is_string($key)||strlen($key)!==32) { throw new Failure('credential_key_unavailable',503); }
        return $key;
    }
    /** Domain-separated, expiring proof for a single order's read-only receipt.
     * Never authenticates a customer, applies a payment or authorizes fulfillment.
     */
    public function returnProof(int $order,int $customer,string $external,int $until):string
    {
        if($order<=0||$customer<0||!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$external)||$until<=0)
            throw new Failure('invalid_return_proof',400);
        $key=hash_hkdf('sha256',$this->key(),32,'boltutil:receipt-return:v1');
        return hash_hmac('sha256',implode(':',['v1',0,$order,$customer,$external,$until]),$key);
    }
    public function verifyReturn(?array $attempt,int $order,string $until,string $proof,?int $now=null):bool
    {
        $now=$now??time();
        if(!$attempt||$order<=0||(int)($attempt['order_id']??0)!==$order||
            (int)($attempt['store_id']??-1)!==0||!preg_match('/^[0-9]{10}$/D',$until)||
            (int)$until<$now||(int)$until>$now+86400||!preg_match('/^[a-f0-9]{64}$/D',$proof))return false;
        return hash_equals($this->returnProof($order,(int)($attempt['customer_id']??-1),(string)($attempt['external_id']??''),(int)$until),$proof);
    }
    public function encrypt(string $plain,string $field): string
    {
        $iv=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($plain,'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,$iv,$tag,'boltutil:'.$field,16);
        if ($cipher===false) { throw new Failure('credential_encryption_failed',503); }
        return 'v1:'.base64_encode($iv.$tag.$cipher);
    }
    public function decrypt(string $value,string $field): string
    {
        if (!str_starts_with($value,'v1:')) { throw new Failure('credential_invalid',503); }
        $data=base64_decode(substr($value,3),true);
        if ($data===false||strlen($data)<29) { throw new Failure('credential_invalid',503); }
        $plain=openssl_decrypt(substr($data,28),'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,substr($data,0,12),substr($data,12,16),'boltutil:'.$field);
        if ($plain===false) { throw new Failure('credential_invalid',503); }
        return $plain;
    }
}
