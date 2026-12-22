#!/bin/sh
# Called on GitHub once the emulator runs.
set -u
cd "$(dirname "$0")/../.."
# The browser would show its welcome pages first, and the lock screen would wait for a swipe.
adb shell 'echo "chrome --disable-fre --no-first-run --no-default-browser-check" > /data/local/tmp/chrome-command-line'
adb shell am set-debug-app --persistent com.android.chrome
adb shell locksettings set-disabled true
adb install clients/mobile/build/app/outputs/flutter-apk/app-release.apk
adb logcat -c
sh clients/e2e/run.sh 8323 net.geckox.sitelog.test
result=$?
adb logcat -d > /tmp/logcat.txt
grep -E 'FATAL|flutter *:' /tmp/logcat.txt | tail -40
exit $result
