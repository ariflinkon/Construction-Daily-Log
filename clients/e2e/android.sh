#!/bin/sh
# Called on GitHub: starts a phone with Android 16 and uses the app on it. The backend already runs.
set -eu
cd "$(dirname "$0")/../.."
image='system-images;android-36;google_apis;x86_64'
PATH="$ANDROID_HOME/cmdline-tools/latest/bin:$ANDROID_HOME/platform-tools:$ANDROID_HOME/emulator:$PATH"
# Otherwise one tool puts the phone where the other does not look.
export ANDROID_AVD_HOME="$HOME/.android/avd"
mkdir -p "$ANDROID_AVD_HOME"
yes 2>/dev/null | sdkmanager --install emulator platform-tools "$image" > /dev/null
echo no | avdmanager create avd --force --name test --device pixel_6 --package "$image" > /dev/null
emulator -avd test -no-window -gpu swiftshader_indirect -no-audio -no-boot-anim -no-snapshot -memory 4096 -cores 4 > /tmp/emulator.log 2>&1 &
say() { echo "--- $(date +%T) $1"; }
say 'waiting for the phone'
timeout 120 adb wait-for-device || { tail -30 /tmp/emulator.log; exit 1; }
for _ in $(seq 150); do
    [ "$(adb shell getprop sys.boot_completed | tr -d '\r')" = 1 ] && break
    sleep 2
done
say 'it is on'
for one in window_animation_scale transition_animation_scale animator_duration_scale; do adb shell settings put global $one 0; done
# The browser would show its welcome pages first, and the lock screen would wait for a swipe.
adb shell 'echo "chrome --disable-fre --no-first-run --no-default-browser-check" > /data/local/tmp/chrome-command-line'
adb shell am set-debug-app --persistent com.android.chrome
adb shell locksettings set-disabled true
timeout 180 adb install clients/mobile/build/app/outputs/flutter-apk/app-release.apk
adb logcat -c
say 'the app is on it'
result=0
sh clients/e2e/run.sh 8323 net.geckox.sitelog.test || result=$?
adb logcat -d > /tmp/logcat.txt
grep -E 'FATAL|flutter *:' /tmp/logcat.txt | tail -40 || true
exit $result
