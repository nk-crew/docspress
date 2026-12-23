#!/usr/bin/env bash
# Downloads what the WordPress tests need. Docker unpacks its images in memory, because the disk of a runner is too slow
# to do that while pnpm installs the packages.
set -euo pipefail

sudo systemctl stop docker.socket docker containerd
sudo mount -t tmpfs tmpfs /var/lib/containerd
sudo mount -t tmpfs tmpfs /var/lib/docker
sudo systemctl start containerd docker

node tests/wordpress/run.mjs prepare
