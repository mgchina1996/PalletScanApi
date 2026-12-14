#!/usr/bin/env bash
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP_DIR"

if [ ! -f ".env" ]; then
    echo "[ERROR] 缺少 ${APP_DIR}/.env，请先在 ECS 上创建生产环境配置。" >&2
    exit 1
fi

VISION_FILE="$(grep -E '^GOOGLE_VISION_HOST_PATH=' .env | tail -n1 | cut -d'=' -f2- | tr -d '"'\''\r' || true)"
VISION_FILE="${VISION_FILE:-/etc/pallet-scan/google-vision.json}"
if [ ! -f "$VISION_FILE" ]; then
    echo "[ERROR] 缺少 Google Vision 凭证文件: ${VISION_FILE}" >&2
    exit 1
fi

echo "==> 1. 构建镜像"
DOCKER_BUILDKIT=1 docker compose build

echo "==> 2. 启动/更新容器"
docker compose up -d --remove-orphans

echo "==> 3. 执行数据库迁移"
docker compose exec -T app php artisan migrate --force

echo "==> 4. 检查容器状态"
docker compose ps

echo "==> 5. 清理悬空镜像"
docker image prune -f

echo "==> 部署完成"
