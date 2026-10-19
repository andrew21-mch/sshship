#!/bin/sh
# Build ship downloads into the public site directory.
# The production deploy runs this. Output is not committed.
set -eu
cd "$(dirname "$0")"

version=$(tr -d '[:space:]' < VERSION)
root=$(cd .. && pwd)
out="${SHIP_DIST:-$root/control-plane/public/cli}"
targets="${SHIP_TARGETS:-linux/amd64 linux/arm64 darwin/amd64 darwin/arm64 windows/amd64 windows/arm64}"

mkdir -p "$out"
rm -f "$out"/ship_*.tar.gz "$out"/checksums.txt "$out"/latest.txt
build=$(mktemp -d)
trap 'rm -rf "$build"' EXIT

for spec in $targets; do
  os=${spec%%/*}
  arch=${spec#*/}
  bin="ship"
  if [ "$os" = "windows" ]; then
    bin="ship.exe"
  fi
  echo "Building ${os}/${arch}"
  CGO_ENABLED=0 GOOS="$os" GOARCH="$arch" go build -trimpath -buildvcs=false \
    -ldflags "-s -w -X github.com/stackpilot/ship/internal/cli.Version=${version}" \
    -o "$build/$bin" .
  archive="ship_${version}_${os}_${arch}.tar.gz"
  tar -C "$build" -czf "$out/$archive" "$bin"
  rm -f "$build/$bin"
done

(
  cd "$out"
  sha256sum ship_*.tar.gz > checksums.txt
)
printf '%s\n' "$version" > "$out/latest.txt"
echo "Published ship ${version} to ${out}"
