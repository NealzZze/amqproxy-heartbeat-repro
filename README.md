# amqproxy upstream_error repro

amqproxy closes a consumer connection with `UPSTREAM_ERROR` when the consumer goes quiet
for a bit while the broker is busy delivering messages.

The stack:

- rabbitmq (heartbeat set to 5s in `rabbitmq/rabbitmq.conf` so it fails fast)
- amqproxy in front of it
- a php-amqplib consumer with `prefetch=10000` that only acks once it has a full batch, so it
  goes a while without sending anything back
- a publisher doing ~10 msg/s

## Run

```
docker compose up --build
```

The consumer drops within ~10s, reconnects, drops again:

```
rabbitmq | missed heartbeats from client, timeout: 5s
amqproxy | Connection error #<IO::Error: read ...: Connection reset by peer>
consumer | dropped: PhpAmqpLib\Exception\AMQPConnectionClosedException: UPSTREAM_ERROR(0, 0)
```

With amqproxy v3.0.0 it's a channel close instead — `AMQPProtocolChannelException: UPSTREAM_ERROR` —
which is what we actually get in production. To see that, run with `AMQPROXY_VERSION=v3.0.0 docker compose up --build`.

## Why it happens

amqproxy negotiates a heartbeat with rabbitmq but never sends one itself, it only echoes the
heartbeats rabbitmq sends. While rabbitmq is busy delivering it doesn't send heartbeats, so
there's nothing to echo, and the consumer isn't acking either, so nothing reaches rabbitmq on
that connection. After ~2x the heartbeat rabbitmq drops it for missed heartbeats. Bumping the
publish rate hides it, because the consumer starts acking and an ack counts as traffic.

Stop the publisher and it doesn't happen: an idle broker sends heartbeats, amqproxy echoes
them, the connection stays up.

## It's amqproxy, not the consumer

Run the same consumer straight against rabbitmq (bypassing amqproxy):

```
docker compose --profile control up --build rabbitmq publisher consumer-direct consumer-direct-hb
```

- `consumer-direct` (heartbeat 0): survives — rabbitmq doesn't run heartbeat checks for a client
  that asked for 0.
- `consumer-direct-hb` (heartbeat 5): also survives, because php-amqplib sends its own heartbeats.
  Same 5s heartbeat that kills the connection through amqproxy; the only difference is who's
  sending it.

## To watch it

```
docker compose exec rabbitmq rabbitmqctl list_connections name timeout recv_oct send_oct
```

On the amqproxy connection `recv_oct` stops moving (nothing coming up from the consumer) while
`send_oct` keeps growing (broker still delivering), then it gets closed.

## Suggested fix

amqproxy should send its own heartbeats upstream, not just reply to the broker's.

Tested with amqproxy 3.1.3 and 3.0.0, rabbitmq 4.3.2 and 3.13.7.
