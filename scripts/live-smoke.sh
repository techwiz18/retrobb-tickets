#!/bin/sh
# Spin a disposable RetroBB board from origin/main, install this plugin at
# plugins/<manifest id>, run tests/live.py over real HTTP against MySQL, and
# tear everything down.
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
if [ -z "${RETROBB_ROOT:-}" ]; then
    RETROBB_ROOT="$(cd "$ROOT/../RetroBB" 2>/dev/null && pwd || true)"
else
    RETROBB_ROOT="$(cd "$RETROBB_ROOT" && pwd)"
fi
if [ -z "$RETROBB_ROOT" ] || [ ! -f "$RETROBB_ROOT/bin/migrate.php" ]; then
    echo "live-smoke: set RETROBB_ROOT to a RetroBB checkout" >&2
    exit 2
fi

REF="${RETROBB_REF:-origin/main}"
if [ "${RETROBB_NO_FETCH:-}" != "1" ]; then
    git -C "$RETROBB_ROOT" fetch origin --quiet || echo "live-smoke: fetch failed, using local $REF" >&2
fi

PLUGIN_ID=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["id"])' "$ROOT/plugin.json")
case "$PLUGIN_ID" in
    ''|*[!A-Za-z0-9_-]*)
        echo "live-smoke: invalid plugin id '$PLUGIN_ID'" >&2
        exit 2
        ;;
esac

# Pick a free RetroBB test namespace unless the caller pinned one.
NS="${RETROBB_TEST_NS:-}"
if [ -z "$NS" ]; then
    used="$(docker ps -a --format '{{.Names}}')"
    for n in $(seq 0 99); do
        printf '%s\n' "$used" | grep -Fxq "retrobb-test-$n" && continue
        if command -v ss >/dev/null 2>&1; then
            if ss -ltn 2>/dev/null | grep -qE "[:.]($((8100 + n))|$((8200 + n))|$((8300 + n))) "; then
                continue
            fi
        fi
        NS="$n"
        break
    done
fi
if [ -z "$NS" ]; then
    echo "live-smoke: no free RetroBB test namespace" >&2
    exit 2
fi

WORK="$(mktemp -d "${TMPDIR:-/tmp}/opencode/retrobb-live.XXXXXX" 2>/dev/null || mktemp -d)"
rmdir "$WORK"
cleanup() {
    status=$?
    if [ -d "$WORK" ]; then
        (cd "$WORK" && RETROBB_TEST_NS="$NS" sh scripts/testenv.sh --down) >/dev/null 2>&1 || true
        git -C "$RETROBB_ROOT" worktree remove --force "$WORK" >/dev/null 2>&1 || rm -rf "$WORK"
        git -C "$RETROBB_ROOT" worktree prune >/dev/null 2>&1 || true
    fi
    exit "$status"
}
trap cleanup EXIT INT TERM

git -C "$RETROBB_ROOT" worktree add --detach "$WORK" "$REF" >/dev/null
mkdir -p "$WORK/plugins/$PLUGIN_ID"
cp -a "$ROOT/plugin.json" "$ROOT/bootstrap.php" "$ROOT/migrations" "$ROOT/src" "$ROOT/views" "$WORK/plugins/$PLUGIN_ID/"

echo "live-smoke: building RetroBB test board (namespace $NS)…"
(cd "$WORK" && RETROBB_TEST_NS="$NS" sh scripts/testenv.sh) >/dev/null
echo "live-smoke: running HTTP checks…"
(cd "$WORK" && . ./storage/test.env && python3 "$ROOT/tests/live.py")
