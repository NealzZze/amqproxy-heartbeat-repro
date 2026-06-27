<?php

// Steady publisher. Keeps the broker busy delivering so it never sends heartbeats of its own.

require __DIR__ . '/vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$host  = getenv('RABBIT_HOST') ?: 'rabbitmq';
$port  = (int) (getenv('RABBIT_PORT') ?: 5672);
$queue = getenv('QUEUE') ?: 'repro';
$rate  = (float) (getenv('RATE') ?: 10);

$conn = new AMQPStreamConnection(
    $host, $port, 'guest', 'guest',
    vhost: '/', connection_timeout: 3.0, read_write_timeout: 6, keepalive: true, heartbeat: 0,
);
$ch = $conn->channel();
$ch->queue_declare($queue, durable: true);

fwrite(STDOUT, "[publisher] $rate msg/s -> $queue\n");
$sleep = $rate > 0 ? (int) (1_000_000 / $rate) : 100_000;
$msg = new AMQPMessage('x');
$n = 0;
while (true) {
    $ch->basic_publish($msg, routing_key: $queue);
    if (++$n % 100 === 0) {
        fwrite(STDOUT, "[publisher] sent $n\n");
    }
    usleep($sleep);
}
