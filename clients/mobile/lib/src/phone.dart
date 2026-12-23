import 'dart:io';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:file_selector/file_selector.dart';
import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_web_auth_2/flutter_web_auth_2.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart' hide XFile;
import 'package:just_audio/just_audio.dart';
import 'package:path_provider/path_provider.dart';
import 'package:record/record.dart';
import 'package:share_plus/share_plus.dart';
import 'package:sitelog_core/sitelog_core.dart';
import 'package:sitelog_device/sitelog_device.dart';
import 'package:url_launcher/url_launcher.dart';

import 'background.dart';

typedef Place = ({double latitude, double longitude, int accuracy});

String mimeOf(String name) => switch (name.split('.').last.toLowerCase()) {
  'pdf' => 'application/pdf',
  'jpg' || 'jpeg' => 'image/jpeg',
  'png' => 'image/png',
  'webp' => 'image/webp',
  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'csv' => 'text/csv',
  'xml' => 'application/xml',
  'zip' => 'application/zip',
  _ => 'application/octet-stream',
};

/// Everything the app wants from the phone, in one place, so the tests can put a pretend phone here.
abstract class Phone {
  Vault get vault;
  DeviceKey get key;
  Mic get mic;
  Sound get sound;

  Future<AppInfo> info();

  /// Where this app keeps its files.
  Future<Directory> folder();
  Future<Uri> browse(Uri address, String scheme);
  Future<Net> net();
  Stream<void> get netChanges;

  /// Files of new photos. They still belong to the camera or the gallery.
  Future<List<File>> takePhoto();
  Future<List<File>> choosePhotos(int limit);

  /// Android may end the app while the camera is open. The photo is handed over at the next start.
  Future<List<File>> lostPhotos();

  /// PDFs and pictures, or with [sheets] an Excel or CSV file, out of the files of the phone.
  Future<List<Attachment>> chooseFiles({bool sheets = false});

  /// Where the phone is now. Null when the person says no or the phone does not know.
  Future<Place?> place();

  Future<void> shareText(String text, Rect? from);
  Future<void> shareFile(File file, String name, Rect? from);
  Future<bool> save(File file, String name);
  Future<bool> open(Uri address);
  Future<bool> settings();

  /// Goes on with sending after the app was closed.
  Future<void> sendLater({required bool wifiOnly});
}

/// The microphone. It gives AAC with ADTS headers, 16 kHz, one channel, which is what the AI needs and little to send.
abstract class Mic {
  /// Asks the person when they were not asked before.
  Future<bool> allowed({bool ask = true});
  Future<Stream<Uint8List>> start(String title, String text);
  Future<void> pause();
  Future<void> resume();
  Future<void> stop();

  /// A phone call or another app stops the recording, and gives it back. True means that it runs.
  Stream<bool> get running;

  /// Between 0 and 1.
  Future<double> level();
}

abstract class Sound {
  /// Ends when it was played to the end or stopped. Throws when the file cannot be played.
  Future<void> play(File file, {Duration from = Duration.zero, Duration? to});
  Future<void> stop();
}

class RealPhone implements Phone {
  @override
  final Vault vault = _Keystore();
  @override
  final DeviceKey key = KeystoreKey();
  @override
  final Mic mic = _RealMic();
  @override
  final Sound sound = _RealSound();
  final _device = DeviceApi();
  final _pictures = ImagePicker();

  @override
  Future<AppInfo> info() => _device.info();

  @override
  Future<Directory> folder() async {
    final folder = Directory('${(await getApplicationSupportDirectory()).path}/sitelog')..createSync(recursive: true);
    await _device.keepOutOfBackup(folder.path);
    return folder;
  }

  @override
  Future<Uri> browse(Uri address, String scheme) async {
    try {
      return Uri.parse(await FlutterWebAuth2.authenticate(url: '$address', callbackUrlScheme: scheme));
    } on PlatformException catch (error) {
      if (error.code == 'CANCELED') {
        throw SignInStopped();
      }
      rethrow;
    }
  }

  @override
  Future<Net> net() async {
    final kinds = await Connectivity().checkConnectivity();
    if (kinds.contains(ConnectivityResult.wifi) || kinds.contains(ConnectivityResult.ethernet)) {
      return Net.free;
    }
    return kinds.every((kind) => kind == ConnectivityResult.none) ? Net.none : Net.metered;
  }

  @override
  Stream<void> get netChanges => Connectivity().onConnectivityChanged;

  // The AI reads details of about this size. A newer phone would send four times as much for nothing.
  static const double _side = 2560;
  static const _quality = 85;

  @override
  Future<List<File>> takePhoto() async {
    final photo = await _pictures.pickImage(
      source: ImageSource.camera,
      maxWidth: _side,
      maxHeight: _side,
      imageQuality: _quality,
    );
    return [if (photo != null) File(photo.path)];
  }

  @override
  Future<List<File>> choosePhotos(int limit) async {
    final photos = limit < 2
        ? [
            await _pictures.pickImage(
              source: ImageSource.gallery,
              maxWidth: _side,
              maxHeight: _side,
              imageQuality: _quality,
            ),
          ]
        : await _pictures.pickMultiImage(maxWidth: _side, maxHeight: _side, imageQuality: _quality, limit: limit);
    return [for (final photo in photos.nonNulls) File(photo.path)];
  }

  @override
  Future<List<File>> lostPhotos() async {
    if (!Platform.isAndroid) {
      return [];
    }
    final lost = await _pictures.retrieveLostData();
    return [for (final photo in lost.files ?? const <XFile>[]) File(photo.path)];
  }

  @override
  Future<List<Attachment>> chooseFiles({bool sheets = false}) async {
    const papers = XTypeGroup(
      extensions: ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
      mimeTypes: ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
      uniformTypeIdentifiers: ['com.adobe.pdf', 'public.image'],
    );
    const tables = XTypeGroup(
      extensions: ['xlsx', 'csv'],
      mimeTypes: [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'text/comma-separated-values',
      ],
      uniformTypeIdentifiers: ['org.openxmlformats.spreadsheetml.sheet', 'public.comma-separated-values-text'],
    );
    final files = sheets
        ? [
            ?await openFile(acceptedTypeGroups: [tables]),
          ]
        : await openFiles(acceptedTypeGroups: [papers]);
    return [for (final one in files) Attachment(one.name, await one.readAsBytes())];
  }

  @override
  Future<Place?> place() async {
    try {
      var allowed = await Geolocator.checkPermission();
      if (allowed == LocationPermission.denied) {
        allowed = await Geolocator.requestPermission();
      }
      if (allowed != LocationPermission.whileInUse && allowed != LocationPermission.always) {
        return null;
      }
      final at = await Geolocator.getCurrentPosition(
        // Android may first ask to switch its location on, and the time for reading that counts too.
        locationSettings: const LocationSettings(timeLimit: Duration(seconds: 45)),
      );
      double short(double value) => double.parse(value.toStringAsFixed(6));
      return (latitude: short(at.latitude), longitude: short(at.longitude), accuracy: at.accuracy.round());
    } on Exception {
      // Location is switched off, or there is no signal in the building.
      return null;
    }
  }

  @override
  Future<void> shareText(String text, Rect? from) =>
      SharePlus.instance.share(ShareParams(text: text, sharePositionOrigin: from));

  @override
  Future<void> shareFile(File file, String name, Rect? from) async {
    // Who receives it sees the name of the file, and a wish for another name is not heard for a file that exists.
    final folder = Directory('${(await getTemporaryDirectory()).path}/share');
    if (folder.existsSync()) {
      folder.deleteSync(recursive: true);
    }
    folder.createSync();
    final copy = await file.copy('${folder.path}/$name');
    await SharePlus.instance.share(
      ShareParams(
        files: [XFile(copy.path, mimeType: mimeOf(name))],
        // Without a title the share sheet of the iPhone has an empty heading.
        title: name,
        sharePositionOrigin: from,
      ),
    );
  }

  @override
  Future<bool> save(File file, String name) => _device.save(file.path, name, mimeOf(name));

  @override
  Future<bool> open(Uri address) async {
    try {
      return await launchUrl(address, mode: LaunchMode.externalApplication);
    } on PlatformException {
      return false;
    }
  }

  @override
  Future<bool> settings() => _device.openSettings();

  @override
  Future<void> sendLater({required bool wifiOnly}) => scheduleSending(wifiOnly: wifiOnly);
}

class _Keystore implements Vault {
  // The background worker sends while the phone is locked, so the tokens are readable after the first unlock.
  static const _storage = FlutterSecureStorage(
    iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock_this_device),
  );

  @override
  Future<String?> read(String name) => _storage.read(key: name);

  @override
  Future<void> write(String name, String? value) =>
      value == null ? _storage.delete(key: name) : _storage.write(key: name, value: value);
}

class _RealMic implements Mic {
  final _recorder = AudioRecorder();
  final _device = DeviceApi();

  @override
  Future<bool> allowed({bool ask = true}) => _recorder.hasPermission(request: ask);

  @override
  Future<Stream<Uint8List>> start(String title, String text) async {
    await _device.startRecording(title, text);
    try {
      return await _recorder.startStream(
        const RecordConfig(
          sampleRate: 16000,
          numChannels: 1,
          bitRate: 32000,
          androidConfig: AndroidRecordConfig(audioSource: AndroidAudioSource.voiceRecognition),
          iosConfig: IosRecordConfig(
            categoryOptions: [
              IosAudioCategoryOption.mixWithOthers,
              IosAudioCategoryOption.defaultToSpeaker,
              IosAudioCategoryOption.allowBluetooth,
            ],
          ),
          audioInterruption: AudioInterruptionMode.pauseResume,
          audioRouteChange: AudioRouteChangeMode.follow,
        ),
      );
    } on Object {
      await _device.stopRecording();
      rethrow;
    }
  }

  @override
  Future<void> pause() => _recorder.pause();

  @override
  Future<void> resume() => _recorder.resume();

  @override
  Future<void> stop() async {
    await _recorder.stop();
    await _device.stopRecording();
  }

  @override
  Stream<bool> get running => _recorder.onStateChanged().map((state) => state == RecordState.record);

  @override
  Future<double> level() async {
    // Decibels below the loudest. Below 50 is silence on a building site.
    final now = (await _recorder.getAmplitude()).current;
    return now.isFinite ? (1 + now / 50).clamp(0, 1) : 0;
  }
}

class _RealSound implements Sound {
  final _player = AudioPlayer();

  @override
  Future<void> play(File file, {Duration from = Duration.zero, Duration? to}) async {
    await _player.stop();
    await _player.setFilePath(file.path);
    await _player.setClip(start: from, end: to);
    await _player.play();
    await _player.stop();
  }

  @override
  Future<void> stop() => _player.stop();
}
