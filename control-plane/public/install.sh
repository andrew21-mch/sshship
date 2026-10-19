#!/bin/sh
# Install the ship CLI. Served as https://sshship.cloud/install.sh
#   curl -fsSL https://sshship.cloud/install.sh | sh
set -eu

base="${SHIP_BASE_URL:-https://sshship.cloud}"
base=${base%/}

os=$(printf '%s' "${SHIP_OS:-$(uname -s)}" | tr '[:upper:]' '[:lower:]')
case "$os" in
  linux|darwin) ;;
  *)
    echo "ship: unsupported system: $os" >&2
    echo "Windows: irm https://sshship.cloud/install.ps1 | iex" >&2
    exit 1
    ;;
esac

raw_arch="${SHIP_ARCH:-$(uname -m)}"
case "$raw_arch" in
  x86_64|amd64) arch="amd64" ;;
  arm64|aarch64) arch="arm64" ;;
  *)
    echo "ship: unsupported architecture: $raw_arch" >&2
    exit 1
    ;;
esac

if ! command -v curl >/dev/null 2>&1; then
  echo "ship: curl is required" >&2
  exit 1
fi

if [ -n "${SHIP_VERSION:-}" ]; then
  version="$SHIP_VERSION"
else
  version=$(curl -fsSL "${base}/cli/latest.txt" | tr -d '[:space:]') || {
    echo "ship: could not read ${base}/cli/latest.txt" >&2
    exit 1
  }
fi
if [ -z "$version" ]; then
  echo "ship: empty version from ${base}/cli/latest.txt" >&2
  exit 1
fi

archive="ship_${version}_${os}_${arch}.tar.gz"
url="${base}/cli/${archive}"

if [ "${SHIP_DRY_RUN:-}" = "1" ]; then
  printf '%s\n' "$url"
  exit 0
fi

if ! command -v curl >/dev/null 2>&1; then
  echo "ship: curl is required" >&2
  exit 1
fi

if [ -n "${SHIP_INSTALL_DIR:-}" ]; then
  dest="$SHIP_INSTALL_DIR"
elif [ "$(id -u)" -eq 0 ]; then
  dest="/usr/local/bin"
else
  dest="${HOME}/.local/bin"
fi
mkdir -p "$dest"

tmpdir=$(mktemp -d)
trap 'rm -rf "$tmpdir"' EXIT

echo "Downloading ${archive}"
curl -fsSL "$url" -o "${tmpdir}/${archive}"
curl -fsSL "${base}/cli/checksums.txt" -o "${tmpdir}/checksums.txt"

want=$(awk -v file="$archive" '$2 == file { print $1; exit }' "${tmpdir}/checksums.txt")
if [ -z "$want" ]; then
  echo "ship: checksums.txt has no entry for ${archive}" >&2
  exit 1
fi
if command -v sha256sum >/dev/null 2>&1; then
  got=$(sha256sum "${tmpdir}/${archive}" | awk '{ print $1 }')
elif command -v shasum >/dev/null 2>&1; then
  got=$(shasum -a 256 "${tmpdir}/${archive}" | awk '{ print $1 }')
else
  echo "ship: need sha256sum or shasum to verify the download" >&2
  exit 1
fi
if [ "$got" != "$want" ]; then
  echo "ship: checksum mismatch for ${archive}" >&2
  exit 1
fi

tar -xzf "${tmpdir}/${archive}" -C "$tmpdir" ship
cp "${tmpdir}/ship" "${dest}/ship"
chmod 755 "${dest}/ship"

echo "Installed ship ${version} to ${dest}/ship"
case ":${PATH}:" in
  *":${dest}:"*) ;;
  *)
    echo "Add it to your PATH:"
    echo "  export PATH=\"${dest}:\$PATH\""
    ;;
esac
echo "Then run: ship login"
