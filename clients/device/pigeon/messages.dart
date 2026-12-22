import 'package:pigeon/pigeon.dart';

// cd clients/device && dart run pigeon --input pigeon/messages.dart
@ConfigurePigeon(
  PigeonOptions(
    dartOut: 'lib/src/messages.g.dart',
    kotlinOut: 'android/src/main/kotlin/net/geckox/sitelog_device/Messages.g.kt',
    kotlinOptions: KotlinOptions(package: 'net.geckox.sitelog_device'),
    swiftOut: 'ios/sitelog_device/Sources/sitelog_device/Messages.g.swift',
    dartPackageName: 'sitelog_device',
  ),
)
class AppInfo {
  AppInfo(this.platform, this.device, this.version, this.build, this.fromStore);

  /// android or ios
  String platform;

  /// What the owner sees in the list of devices, such as "Samsung SM-A145F".
  String device;
  String version;
  int build;

  /// Installed by the store, which then also brings the updates.
  bool fromStore;
}

@HostApi()
abstract class DeviceApi {
  AppInfo info();

  /// X then Y of the key of this installation. It is made at the first call.
  @TaskQueue(type: TaskQueueType.serialBackgroundThread)
  Uint8List publicKey();

  /// ECDSA with SHA-256, in DER.
  @TaskQueue(type: TaskQueueType.serialBackgroundThread)
  Uint8List sign(Uint8List message);

  @TaskQueue(type: TaskQueueType.serialBackgroundThread)
  void forgetKey();

  /// Android stops the microphone of an app that is not visible, unless a notification says that it records.
  void startRecording(String title, String text);

  void stopRecording();

  /// The person chooses the place. False when they changed their mind.
  @async
  bool save(String path, String name, String mime);

  /// Where a permission can be given that was refused.
  bool openSettings();

  /// Unsent work of a company does not belong in somebody's private cloud.
  void keepOutOfBackup(String path);
}
