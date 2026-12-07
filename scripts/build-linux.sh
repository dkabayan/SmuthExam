#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CLIENT_DIR="$ROOT_DIR/client"
OUT_DIR="$ROOT_DIR/dist/linux"

if [[ "${1:-}" == "--install-deps" ]]; then
  echo "[SmuthExam] Installing Ubuntu/Debian build dependencies..."
  sudo apt-get update
  sudo apt-get install -y \
    libwebkit2gtk-4.1-dev \
    build-essential \
    curl \
    wget \
    file \
    libxdo-dev \
    libssl-dev \
    libayatana-appindicator3-dev \
    librsvg2-dev \
    patchelf
fi

echo "[SmuthExam] Building Linux binaries (.deb + .AppImage)..."
cd "$CLIENT_DIR"
npx tauri build --bundles deb,appimage

mkdir -p "$OUT_DIR"
cp -f "$CLIENT_DIR/src-tauri/target/release/smuthexam" "$OUT_DIR/smuthexam"

DEB_FILE="$(find "$CLIENT_DIR/src-tauri/target/release/bundle/deb" -maxdepth 1 -name '*.deb' | head -n 1 || true)"
if [[ -n "$DEB_FILE" ]]; then
  cp -f "$DEB_FILE" "$OUT_DIR/"
fi

APPIMAGE_FILE="$(find "$CLIENT_DIR/src-tauri/target/release/bundle/appimage" -maxdepth 1 -name '*.AppImage' | head -n 1 || true)"
if [[ -n "$APPIMAGE_FILE" ]]; then
  cp -f "$APPIMAGE_FILE" "$OUT_DIR/"
fi

echo "[SmuthExam] Done! Output in $OUT_DIR:"
ls -lh "$OUT_DIR"
