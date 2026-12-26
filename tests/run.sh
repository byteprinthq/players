#!/usr/bin/env bash
# run.sh <panel>: every test, on a test panel of this computer that has the extension installed. Not on a panel people use.
# lift.php, attack.php, games.php and panel.php each make a server of their own on the panel and delete it again. Exit 0 when everything is right.
[ -n "$1" ] || { echo "usage: run.sh <panel>"; exit 2; }
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; box=$1-panel-1; bad=0
trap 'docker exec "$box" rm -rf /tmp/plrs-run' EXIT
docker exec "$box" sh -c 'rm -rf /tmp/plrs-run; mkdir -p /tmp/plrs-run' && tar -cf - php tests resources database plans.json | docker exec -i "$box" tar -C /tmp/plrs-run -xf - || exit 2
for test in units desk others plans lift attack games panel; do
    echo "--- $test"
    out=$(docker exec "$box" timeout 900 php "/tmp/plrs-run/tests/$test.php" 2>&1) || { bad=1; echo "$out" | grep '^WRONG' | head -40; }
    echo "$out" | tail -1
done
exit $bad
