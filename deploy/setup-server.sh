#!/usr/bin/env bash
# One-time preparation of a fresh Ubuntu 24.04 VPS. Run as root:
#   curl -fsSL https://raw.githubusercontent.com/<owner>/FLTS/main/deploy/setup-server.sh -o setup.sh && bash setup.sh
# or copy the file over with scp. It is safe to run twice.
# Password login is NOT switched off here; do that with --lock-ssh only after `ssh deploy@<IP>` works.
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Run as root." >&2; exit 1; }
DEPLOY_USER=deploy

if [ "${1:-}" = "--lock-ssh" ]; then
  # Only key logins from now on; root cannot log in over SSH.
  [ -s "/home/$DEPLOY_USER/.ssh/authorized_keys" ] || { echo "No key for $DEPLOY_USER yet; refusing to lock SSH." >&2; exit 1; }
  printf 'PasswordAuthentication no\nKbdInteractiveAuthentication no\nPermitRootLogin no\n' > /etc/ssh/sshd_config.d/90-flts.conf
  systemctl reload ssh
  echo "SSH now accepts keys only; root login is off."
  exit 0
fi

export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get -y upgrade
apt-get install -y ca-certificates curl git ufw unattended-upgrades fail2ban

# Security updates install themselves.
dpkg-reconfigure -f noninteractive unattended-upgrades

# Firewall: SSH, HTTP (Let's Encrypt and redirect) and HTTPS only. MySQL, Chroma and the AI service stay inside Docker.
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable

# Swap keeps a memory spike from killing MySQL on a 4 GB server; it only slows things down.
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 4G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
  echo 'vm.swappiness=10' > /etc/sysctl.d/90-flts.conf
  sysctl --system >/dev/null
fi

# Docker Engine and the compose plugin from Docker's own repository.
if ! command -v docker >/dev/null; then
  curl -fsSL https://get.docker.com | sh
fi
# Docker logs rotate instead of filling the disk.
cat > /etc/docker/daemon.json <<'JSON'
{ "log-driver": "json-file", "log-opts": { "max-size": "20m", "max-file": "3" } }
JSON
systemctl restart docker

# A normal user runs the stack; it gets the same SSH key root was created with.
if ! id "$DEPLOY_USER" >/dev/null 2>&1; then
  adduser --disabled-password --gecos "" "$DEPLOY_USER"
fi
usermod -aG docker,sudo "$DEPLOY_USER"
install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh"
if [ -s /root/.ssh/authorized_keys ]; then
  install -m 600 -o "$DEPLOY_USER" -g "$DEPLOY_USER" /root/.ssh/authorized_keys "/home/$DEPLOY_USER/.ssh/authorized_keys"
fi
# sudo without a password for the deploy user (key-only login protects it).
echo "$DEPLOY_USER ALL=(ALL) NOPASSWD:ALL" > "/etc/sudoers.d/90-$DEPLOY_USER"
chmod 440 "/etc/sudoers.d/90-$DEPLOY_USER"

echo
echo "Done. Next:"
echo "  1. From your computer: ssh $DEPLOY_USER@<server IP>   (must work before step 2)"
echo "  2. As root here:       bash setup.sh --lock-ssh"
