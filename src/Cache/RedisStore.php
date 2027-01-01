<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Redis;

/** Redis or Valkey, through the redis extension. */
final readonly class RedisStore implements Store
{
    public function __construct(private Redis $redis, private string $prefix = '')
    {
    }

    public static function connect(CacheConfig $config): self
    {
        $redis = new Redis();
        $redis->connect($config->redisHost, $config->redisPort, 2.0);
        $config->redisPassword === '' || $redis->auth($config->redisPassword);

        return new self($redis, $config->prefix);
    }

    public function get(string $key): ?string
    {
        $value = $this->redis->get($this->prefix.$key);

        return is_string($value) ? $value : null;
    }

    public function put(string $key, string $value, ?int $seconds): void
    {
        $this->redis->set($this->prefix.$key, $value, $seconds === null ? [] : ['ex' => max($seconds, 1)]);
    }

    public function add(string $key, string $value, ?int $seconds): bool
    {
        return $this->redis->set($this->prefix.$key, $value, $seconds === null ? ['nx'] : ['nx', 'ex' => max($seconds, 1)]) === true;
    }

    public function increment(string $key, int $by, ?int $seconds): int
    {
        $script = "local total = redis.call('incrby', KEYS[1], ARGV[1])
            if total == tonumber(ARGV[1]) and ARGV[2] ~= '' then redis.call('expire', KEYS[1], ARGV[2]) end
            return total";
        $total = $this->redis->eval($script, [$this->prefix.$key, (string) $by, (string) $seconds], 1);

        return is_int($total) ? $total : 0;
    }

    public function forgetIf(string $key, string $value): bool
    {
        $script = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) end return 0";

        return $this->redis->eval($script, [$this->prefix.$key, $value], 1) === 1;
    }

    public function forget(string $key): void
    {
        $this->redis->del($this->prefix.$key);
    }

    /** Only the keys with our prefix: the same server can hold other data. */
    public function flush(): void
    {
        $cursor = null;

        do {
            $keys = $this->redis->scan($cursor, $this->prefix.'*', 1000);

            if (is_array($keys) && $keys !== []) {
                $this->redis->del($keys);
            }
        } while ($cursor > 0);
    }
}
