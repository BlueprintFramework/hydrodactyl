#!/bin/ash
# Sizes the PHP-FPM worker pool for the machine the container is running on.
#
# Workers = min(cores * PHP_FPM_WORKERS_PER_CORE, usable RAM / PHP_FPM_WORKER_MEMORY_MB),
# never fewer than PHP_FPM_MIN_CHILDREN. Container limits (cgroup v1/v2) are respected,
# so a `--cpus 2 --memory 1g` container is sized as a 2-core/1 GiB machine, not as the host.
#
# Overrides (environment):
#   PHP_FPM_MAX_CHILDREN       skip detection and use exactly this many workers
#   PHP_FPM_MIN_CHILDREN       floor for the detected value (default 9)
#   PHP_FPM_WORKERS_PER_CORE   default 4; panel requests spend much of their time waiting on MySQL/Redis/Wings
#   PHP_FPM_WORKER_MEMORY_MB   estimated memory per worker (default 64)
#   PHP_FPM_RESERVED_MEMORY_MB memory kept for nginx, the queue worker and the OS (default 256)
#
# Usage: tune-php-fpm.sh <path to php-fpm pool config>
set -e

conf="${1:-/usr/local/etc/php-fpm.conf}"

min_children="${PHP_FPM_MIN_CHILDREN:-9}"
per_core="${PHP_FPM_WORKERS_PER_CORE:-4}"
worker_mb="${PHP_FPM_WORKER_MEMORY_MB:-64}"
reserved_mb="${PHP_FPM_RESERVED_MEMORY_MB:-256}"

detect_cores() {
  cores=$(nproc 2>/dev/null || echo 1)

  # cgroup v2: "max 100000" or "<quota> <period>"
  if [ -r /sys/fs/cgroup/cpu.max ]; then
    read -r quota period < /sys/fs/cgroup/cpu.max
  # cgroup v1
  elif [ -r /sys/fs/cgroup/cpu/cpu.cfs_quota_us ]; then
    quota=$(cat /sys/fs/cgroup/cpu/cpu.cfs_quota_us)
    period=$(cat /sys/fs/cgroup/cpu/cpu.cfs_period_us)
  fi

  if [ -n "$quota" ] && [ "$quota" != "max" ] && [ "$quota" -gt 0 ] 2>/dev/null && [ "$period" -gt 0 ] 2>/dev/null; then
    limited=$(( (quota + period - 1) / period ))
    [ "$limited" -lt "$cores" ] && cores=$limited
  fi

  [ "$cores" -lt 1 ] && cores=1
  echo "$cores"
}

detect_memory_mb() {
  host_mb=$(awk '/^MemTotal:/ { print int($2 / 1024) }' /proc/meminfo)
  limit=""

  if [ -r /sys/fs/cgroup/memory.max ]; then
    limit=$(cat /sys/fs/cgroup/memory.max)
  elif [ -r /sys/fs/cgroup/memory/memory.limit_in_bytes ]; then
    limit=$(cat /sys/fs/cgroup/memory/memory.limit_in_bytes)
  fi

  # "max" (v2) or a huge sentinel (v1) means unlimited; awk avoids shell integer overflow.
  if [ -n "$limit" ] && [ "$limit" != "max" ]; then
    limit_mb=$(awk -v b="$limit" 'BEGIN { print int(b / 1048576) }')
    if [ "$limit_mb" -gt 0 ] && [ "$limit_mb" -lt "$host_mb" ]; then
      echo "$limit_mb"
      return
    fi
  fi

  echo "$host_mb"
}

cores=$(detect_cores)
memory_mb=$(detect_memory_mb)

if [ -n "$PHP_FPM_MAX_CHILDREN" ]; then
  max_children="$PHP_FPM_MAX_CHILDREN"
  reason="PHP_FPM_MAX_CHILDREN"
else
  by_cpu=$(( cores * per_core ))
  usable_mb=$(( memory_mb - reserved_mb ))
  [ "$usable_mb" -lt "$worker_mb" ] && usable_mb="$worker_mb"
  by_memory=$(( usable_mb / worker_mb ))

  max_children="$by_cpu"
  reason="cpu"
  if [ "$by_memory" -lt "$max_children" ]; then
    max_children="$by_memory"
    reason="memory"
  fi
  if [ "$max_children" -lt "$min_children" ]; then
    max_children="$min_children"
    reason="minimum"
  fi
fi

# Keep the spare-server window proportional; php-fpm requires min_spare <= start <= max_spare <= max_children.
start_servers=$(( max_children / 4 ));    [ "$start_servers" -lt 2 ] && start_servers=2
min_spare=$(( max_children / 8 ));        [ "$min_spare" -lt 2 ] && min_spare=2
max_spare=$(( max_children / 2 ));        [ "$max_spare" -lt 4 ] && max_spare=4
[ "$max_spare" -gt "$max_children" ] && max_spare="$max_children"
[ "$start_servers" -gt "$max_spare" ] && start_servers="$max_spare"
[ "$min_spare" -gt "$start_servers" ] && min_spare="$start_servers"

sed -i \
  -e "s/^pm\.max_children *=.*/pm.max_children = ${max_children}/" \
  -e "s/^pm\.start_servers *=.*/pm.start_servers = ${start_servers}/" \
  -e "s/^pm\.min_spare_servers *=.*/pm.min_spare_servers = ${min_spare}/" \
  -e "s/^pm\.max_spare_servers *=.*/pm.max_spare_servers = ${max_spare}/" \
  "$conf"

echo "PHP-FPM: ${cores} cores, ${memory_mb} MiB RAM -> max_children=${max_children} (limited by ${reason}), start=${start_servers}, spare=${min_spare}-${max_spare}"
