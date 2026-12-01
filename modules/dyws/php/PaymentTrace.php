<?php
declare(strict_types=1);

namespace dyws;

/** An append-only processing journal. Store structured references, never raw request bodies. */
final class PaymentTrace
{
    public function __construct(private Store $store)
    {
        $store->sqliteSchema("CREATE TABLE IF NOT EXISTS payment_processing_trace (
            id INTEGER PRIMARY KEY, tenant TEXT NOT NULL, occurred_at TEXT NOT NULL,
            flow TEXT NOT NULL, subject TEXT, operation TEXT NOT NULL, phase TEXT NOT NULL,
            correlation TEXT NOT NULL, provider_event TEXT, provider_request TEXT,
            session TEXT, intent TEXT, refund TEXT, charge TEXT, attempt TEXT, amount INTEGER,
            currency TEXT, outcome TEXT, http_status INTEGER
        );
        CREATE INDEX IF NOT EXISTS payment_processing_trace_subject
            ON payment_processing_trace (tenant,flow,subject,id);
        CREATE INDEX IF NOT EXISTS payment_processing_trace_correlation ON payment_processing_trace (tenant,correlation);
        CREATE TRIGGER IF NOT EXISTS payment_processing_trace_immutable_update
            BEFORE UPDATE ON payment_processing_trace BEGIN SELECT RAISE(ABORT,'Payment trace is append only'); END;
        CREATE TRIGGER IF NOT EXISTS payment_processing_trace_immutable_delete
            BEFORE DELETE ON payment_processing_trace BEGIN SELECT RAISE(ABORT,'Payment trace is append only'); END;");
    }

    public function record(string $flow, string $operation, string $phase, string $correlation, array $fields = []): void
    {
        $reference = static fn($value) => is_string($value) && preg_match('/^[A-Za-z0-9_.-]{1,255}$/D',$value) ? $value : null;
        $stamp = (new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
        $this->store->execute('INSERT INTO payment_processing_trace (tenant,occurred_at,flow,subject,operation,phase,correlation,
            provider_event,provider_request,session,intent,refund,charge,attempt,amount,currency,outcome,http_status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[
            $this->store->tenant,$stamp,$flow,$reference($fields['subject'] ?? null),$operation,$phase,$correlation,
            $reference($fields['event'] ?? null),$reference($fields['request'] ?? null),$reference($fields['session'] ?? null),
            $reference($fields['intent'] ?? null),$reference($fields['refund'] ?? null),$reference($fields['charge'] ?? null),
            $reference($fields['attempt'] ?? null),is_int($fields['amount'] ?? null) ? $fields['amount'] : null,
            $reference($fields['currency'] ?? null),$reference($fields['outcome'] ?? null),
            is_int($fields['http'] ?? null) ? $fields['http'] : null,
        ]);
    }

    public static function stripeFields(array $object): array
    {
        $id = is_string($object['id'] ?? null) ? $object['id'] : '';
        $meta = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        return [
            'subject'=>$meta['dyws_accommodation'] ?? $meta['order_id'] ?? $object['client_reference_id'] ?? null,
            'attempt'=>$meta['attempt'] ?? $meta['refund_request'] ?? null,
            'session'=>str_starts_with($id,'cs_') ? $id : null,
            'refund'=>str_starts_with($id,'re_') ? $id : null,
            'intent'=>str_starts_with($id,'pi_') ? $id : ($object['payment_intent'] ?? null),
            'charge'=>str_starts_with($id,'ch_') ? $id : ($object['charge'] ?? null),
            'amount'=>$object['amount_total'] ?? $object['amount'] ?? $object['line_items'][0]['price_data']['unit_amount'] ?? null,
            'currency'=>$object['currency'] ?? $object['line_items'][0]['price_data']['currency'] ?? null,
            'outcome'=>$object['payment_status'] ?? $object['status'] ?? null,
            'request'=>$object['_dyws_request_id'] ?? null,
        ];
    }

    public function accommodationActivity(string $id): array
    {
        return $this->store->query("SELECT occurred_at,operation,phase,provider_event,provider_request,session,intent,refund,
            amount,currency,outcome FROM payment_processing_trace WHERE tenant=? AND flow='accommodation' AND subject=?
            ORDER BY id DESC LIMIT 100",[$this->store->tenant,$id]);
    }

    public function captureExistingLedger(): void
    {
        $tables = [
            'accommodation_payments'=>['accommodation','stay','intent','state','refund_id'],
            'accommodation_balances'=>['accommodation','stay','intent','state',null],
            'accommodation_refunds'=>['accommodation','stay','intent','state','provider_id'],
            'payment_attempts'=>['ordering','order_id','payment_intent','status',null],
            'payment_refund_deltas'=>['ordering','order_id',null,null,null],
        ];
        $this->store->transaction(function () use ($tables) {
            foreach ($tables as $table => [$flow,$subject,$intent,$state,$refund]) {
                if (!$this->store->tableExists($table)) continue;
                foreach ($this->store->query("SELECT * FROM $table WHERE tenant=?",[$this->store->tenant]) as $row) {
                    $reference = $row['id'] ?? $row['nonce'] ?? $row['event_id'];
                    $key = hash('sha256','ledger|'.$table.'|'.$reference);
                    if ($this->store->query('SELECT 1 FROM payment_processing_trace WHERE tenant=? AND correlation=?',
                        [$this->store->tenant,$key])) continue;
                    $this->record($flow,$table,'historical_snapshot',$key,[
                        'subject'=>$row[$subject],'event'=>$row['event_id'] ?? null,'session'=>$row['session_id'] ?? null,
                        'intent'=>$intent===null ? null : ($row[$intent] ?? null),
                        'refund'=>$refund===null ? null : ($row[$refund] ?? null),
                        'attempt'=>$reference,'amount'=>(int)$row['amount'],'currency'=>$row['currency'] ?? null,
                        'outcome'=>$state===null ? 'refund_delta' : $row[$state],
                    ]);
                }
            }
        });
    }

    public function around(string $flow, string $operation, array $fields, callable $action): mixed
    {
        $correlation = bin2hex(random_bytes(16));
        $this->record($flow,$operation,'request',$correlation,$fields);
        try {
            $result = $action();
        } catch (\Throwable $error) {
            $this->record($flow,$operation,'failed',$correlation,array_replace($fields,[
                'outcome'=>'error','http'=>$error instanceof ApiError ? $error->http : (method_exists($error,'getHttpStatus') ? $error->getHttpStatus() : null),
                'request'=>method_exists($error,'getRequestId') ? $error->getRequestId() : null,
            ]));
            throw $error;
        }
        $extracted = is_array($result) ? array_filter(self::stripeFields($result),static fn($value) => $value !== null) : [];
        $this->record($flow,$operation,'response',$correlation,array_replace($fields,['outcome'=>'ok'],$extracted));
        return $result;
    }
}
