<?php

// Batching consumer: holds messages unacked until it has a full batch, so for a while it
// sends nothing back to the broker (no acks, and heartbeat is off). That's what triggers
// the amqproxy issue. Pointed straight at rabbitmq instead, it's fine.

require __DIR__ . '/vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Exception\AMQPNoDataException;

$host      = getenv('RABBIT_HOST') ?: 'amqproxy';
$port      = (int) (getenv('RABBIT_PORT') ?: 5673);
$queue     = getenv('QUEUE') ?: 'repro';
$prefetch  = (int) (getenv('PREFETCH') ?: 10000);
$batch     = (int) (getenv('BATCH_SIZE') ?: 10000);
$heartbeat = (int) (getenv('HEARTBEAT') ?: 0);
// php-amqplib only emits heartbeats from inside wait(), so give the socket enough room.
$rwTimeout = $heartbeat > 0 ? max(2 * $heartbeat + 2, 3) : 3;

function out(string $m): void { fwrite(STDOUT, "[consumer] $m\n"); }

out("connecting to $host:$port heartbeat=$heartbeat prefetch=$prefetch batch=$batch");

$conn = new AMQPStreamConnection(
    $host, $port, 'guest', 'guest',
    vhost: '/', connection_timeout: 3.0, read_write_timeout: $rwTimeout,
    keepalive: true, heartbeat: $heartbeat,
);
$ch = $conn->channel();
$ch->queue_declare($queue, durable: true);
$ch->basic_qos(0, $prefetch, false);

$pending = [];
$ch->basic_consume($queue, callback: function (AMQPMessage $msg) use (&$pending, $batch, $ch): void {
    $pending[] = $msg->getDeliveryTag();
    $n = count($pending);
    if ($n >= $batch) {
        $ch->basic_ack((int) end($pending), true);
        out("acked batch of $n");
        $pending = [];
    } elseif ($n % 200 === 0) {
        out("$n unacked, nothing sent upstream");
    }
});

out('consuming');
try {
    while ($ch->is_consuming()) {
        try {
            $ch->wait(timeout: 1);
        } catch (AMQPTimeoutException | AMQPNoDataException) {
            continue;
        }
    }
} catch (\Throwable $e) {
    out('dropped: ' . get_class($e) . ': ' . $e->getMessage());
    exit(1);
}
