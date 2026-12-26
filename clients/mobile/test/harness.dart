import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';
import 'dart:ui' show Rect, Size;

import 'package:clock/clock.dart';
import 'package:flutter/services.dart' show Uint8List;
import 'package:flutter/widgets.dart' show RawImage, SizedBox;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:sitelog/src/home.dart';
import 'package:sitelog/src/phone.dart';
import 'package:sitelog/src/site.dart';
import 'package:sitelog/src/ui.dart' show Waiting;
import 'package:sitelog_core/sitelog_core.dart';
import 'package:sitelog_device/sitelog_device.dart';

/// Real answers of the server, made by clients/core/test_live/sample_test.dart. Every test gets its own copy.
Json readSample() => jsonDecode(File('test/sample.json').readAsStringSync()) as Json;

/// The same for the pages of money, people, store and papers, in both languages. Nobody changes these.
final Json works = jsonDecode(File('test/works.json').readAsStringSync()) as Json;

/// A record of the sample by its kind.
String made(String kind) => (works['made'] as Json)[kind] as String;

class FakeVault implements Vault {
  final Map<String, String> values = {};

  @override
  Future<String?> read(String name) async => values[name];

  @override
  Future<void> write(String name, String? value) async => value == null ? values.remove(name) : values[name] = value;
}

class FakeKey implements DeviceKey {
  bool forgotten = false;

  @override
  Future<String> public() async => 'key';

  @override
  Future<String> sign(Uint8List message) async => 'signature';

  @override
  Future<void> forget() async => forgotten = true;
}

class FakeMic implements Mic {
  bool allows = true;
  bool wasAsked = true;
  StreamController<Uint8List>? sound;
  final states = StreamController<bool>.broadcast();

  @override
  Future<bool> allowed({bool ask = true}) async => ask ? wasAsked = allows : wasAsked && allows;

  @override
  Future<Stream<Uint8List>> start(String title, String text) async => (sound = StreamController()).stream;

  /// 80 frames of 64 ms, as a phone gives them: in pieces that end anywhere.
  void hears() {
    final bytes = File('../core/test/five_seconds.aac').readAsBytesSync();
    for (var at = 0; at < bytes.length; at += 700) {
      sound!.add(Uint8List.sublistView(bytes, at, at + 700 < bytes.length ? at + 700 : bytes.length));
    }
  }

  @override
  Future<void> pause() async {}

  @override
  Future<void> resume() async {}

  @override
  Future<void> stop() async => unawaited(sound?.close());

  @override
  Stream<bool> get running => states.stream;

  @override
  Future<double> level() async => 0.6;
}

class FakeSound implements Sound {
  final played = <String>[];

  @override
  Future<void> play(File file, {Duration from = Duration.zero, Duration? to}) async => played.add(file.path);

  @override
  Future<void> stop() async {}
}

class FakePhone implements Phone {
  FakePhone(this.root);

  final Directory root;
  AppInfo app = AppInfo(platform: 'android', device: 'Test phone', version: '1.0.0', build: 1, fromStore: true);
  Net network = Net.free;
  List<File> pictures = [];
  final shared = <String>[];
  final opened = <Uri>[];
  final saved = <String>[];
  bool opens = true;
  Place? spot;
  List<Attachment> files = [];
  int laters = 0;
  final changes = StreamController<void>.broadcast();

  @override
  final FakeVault vault = FakeVault();
  @override
  final FakeKey key = FakeKey();
  @override
  final FakeMic mic = FakeMic();
  @override
  final FakeSound sound = FakeSound();

  @override
  Future<AppInfo> info() async => app;
  @override
  Future<Directory> folder() async => root;
  @override
  Future<Uri> browse(Uri address, String scheme) async => throw SignInStopped();
  @override
  Future<Net> net() async => network;
  @override
  Stream<void> get netChanges => changes.stream;
  @override
  Future<List<File>> takePhoto() async => pictures;
  @override
  Future<List<File>> choosePhotos(int limit) async => pictures;
  @override
  Future<List<Attachment>> chooseFiles({bool sheets = false}) async => files;
  @override
  Future<Place?> place() async => spot;
  @override
  Future<List<File>> lostPhotos() async => [];
  @override
  Future<void> shareText(String text, Rect? from) async => shared.add(text);
  @override
  Future<void> shareFile(File file, String name, Rect? from) async => shared.add(name);
  @override
  Future<bool> save(File file, String name) async {
    saved.add(name);
    return true;
  }

  @override
  Future<bool> open(Uri address) async {
    opened.add(address);
    return opens;
  }

  @override
  Future<bool> settings() async => true;
  @override
  Future<void> sendLater({required bool wifiOnly}) async => laters++;
}

/// Answers like the server. A test puts its own answers in [answers], for example 'POST /me/deletion'.
class FakeServer extends http.BaseClient {
  FakeServer(this.sample) {
    final me = sample['me'] as Json;
    answers.addAll({
      'GET /me': (_) => me,
      'PATCH /me': (request) => (me['user'] as Json)..addAll(jsonDecode(request.body) as Json),
      'GET /app/config': (_) => sample['config'],
      'GET /app/release': (_) => {'newest': null, 'update': 'none'},
      'GET /sync': (_) => {'changes': <Json>[], 'cursor': (sample['changes'] as Json)['cursor'], 'has_more': false},
      'GET /notifications': (_) => sample['notifications'],
      'GET /weather': (request) => {
        'days': [
          {'date': request.url.queryParameters['from'], 'condition': 'rain', 'rain': 12.4, 'high': 27.6, 'low': 19.0},
        ],
      },
      'POST /auth/logout': (_) => null,
      'GET /reports/${(sample['report'] as Json)['id']}/file': (_) => utf8.encode('%PDF-1.7'),
      'POST /logs/${sample['approved']}/reports': (_) => sample['report'],
      'GET /logs/${sample['approved']}/whatsapp-summary': (_) => sample['whatsapp'],
    });
    for (final one in (sample['changes'] as Json)['changes'] as List) {
      if ((one as Json)['entity'] == 'project') {
        answers['GET /projects/${(one['data'] as Json)['id']}/materials-ledger'] = (_) => sample['ledger'];
      }
    }
  }

  final Json sample;
  final Map<String, Object? Function(http.Request request)> answers = {};
  final asked = <String>[];
  final unknown = <String>[];
  bool off = false;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    if (off) {
      throw const SocketException('No network');
    }
    final name = '${request.method} ${request.url.path.split('/api/v1').last}';
    asked.add(name);
    final about = request.url.queryParameters.entries.toList()..sort((a, b) => a.key.compareTo(b.key));
    final whole = [
      name.split(' ').last,
      [for (final MapEntry(:key, :value) in about) '$key=$value'].join('&'),
    ].where((one) => one.isNotEmpty).join('?');
    final locale = ((sample['me'] as Json)['user'] as Json)['locale'] as String;
    final kept = request.method == 'GET' ? (works[locale] as Json)[whole] : null;
    final answer =
        answers[name] ??
        (kept != null
            ? (_) => kept
            : RegExp(r'^GET /(photos|record-files)/').hasMatch(name)
            ? (_) => File('../core/test/picture.jpg').readAsBytesSync()
            : null);
    if (answer == null) {
      unknown.add('${request.method} $whole');
      return _json(404, {'ok': false, 'error': _error('NOT_FOUND')});
    }
    final Object? data;
    try {
      data = answer(
        request is http.Request
            ? request
            : (http.Request(request.method, request.url)
                ..headers.addAll(request.headers)
                ..bodyBytes = await request.finalize().toBytes()),
      );
    } on ApiError catch (error) {
      return _json(422, {'ok': false, 'error': _error(error.code, error.details)});
    }
    return data is List<int>
        ? http.StreamedResponse(Stream.value(data), 200)
        : _json(200, {'ok': true, 'data': data, 'request_id': 'r'});
  }

  static Json _error(String code, [Json details = const {}]) => {
    'code': code,
    'message': 'Refused: $code',
    'message_bn': 'হয়নি: $code',
    'details': details,
  };

  static http.StreamedResponse _json(int status, Json body) =>
      http.StreamedResponse(Stream.value(utf8.encode(jsonEncode(body))), status);
}

/// What the AI may do for this company, here and on the server.
void allow(FakeServer server, Store store, String ai, {bool free = false, bool agreed = false}) {
  final me = server.sample['me'] as Json;
  (me['access'] as Json).addAll({'ai': ai, 'ai_free': free});
  (me['user'] as Json)['ai_consent'] = agreed;
  store.setFact('me', jsonEncode(me));
}

class App {
  App._(this.tester, this.site, this.phone, this.server);

  final WidgetTester tester;
  final Site site;
  final FakePhone phone;
  final FakeServer server;

  Json get sample => server.sample;
  Store get store => site.store;
  String get review => sample['review'] as String;
  String get approved => sample['approved'] as String;
  Texts get t => site.texts;

  static Future<App> open(
    WidgetTester tester, {
    String locale = 'bn',
    String theme = 'light',
    double scale = 1,
    Size size = const Size(360, 780),
    bool signedIn = true,
    void Function(FakeServer server, Store? store)? prepare,
  }) async {
    tester.view
      ..devicePixelRatio = 1
      ..physicalSize = size;
    tester.platformDispatcher.textScaleFactorTestValue = scale;
    addTearDown(tester.view.reset);
    addTearDown(tester.platformDispatcher.clearAllTestValues);

    final phone = FakePhone(Directory.systemTemp.createTempSync('sitelog'));
    final server = FakeServer(readSample());
    final user = (server.sample['me'] as Json)['user'] as Json;
    user
      ..['locale'] = locale
      ..['digits'] = locale;
    final choices = <String, Object?>{'locale': locale, 'theme': theme};
    if (signedIn) {
      choices['folder'] = 'me';
      final store = Store.open(Directory('${phone.root.path}/me'))
        ..apply(Changes(server.sample['changes'] as Json))
        ..setFact('me', jsonEncode(server.sample['me']))
        ..setFact('config', jsonEncode(server.sample['config']))
        ..setFact('synced_at', server.sample['at'] as String);
      final picture = File('../core/test/picture.jpg').readAsBytesSync();
      for (final line in store.lines()) {
        for (final photo in store.log(line.id)!.photos) {
          store.file('kept/${photo.id}.jpg')
            ..parent.createSync(recursive: true)
            ..writeAsBytesSync(picture);
        }
      }
      phone.vault.values['tokens'] = jsonEncode({'access': 'a', 'refresh': 'r', 'until': '2100-01-01T00:00:00.000'});
      prepare?.call(server, store);
      store.close();
    } else {
      prepare?.call(server, null);
    }
    File('${phone.root.path}/choices.json').writeAsStringSync(jsonEncode(choices));

    final site = Site(
      phone,
      address: Uri.parse('https://geckox.test/construction-management'),
      newClient: (base, vault, key) => Client(base: base, vault: vault, key: key, http: server),
    );
    await tester.pumpWidget(SiteLog(site));
    await site.start();
    final app = App._(tester, site, phone, server);
    addTearDown(() => phone.root.deleteSync(recursive: true));
    await app.settle();
    return app;
  }

  /// Animations and answers, and then files and pictures, which come from the real disk.
  Future<void> settle() async {
    bool busy() =>
        find.byType(Waiting).evaluate().isNotEmpty ||
        find.byWidgetPredicate((one) => one is RawImage && one.image == null).evaluate().isNotEmpty;
    for (var n = 0; n < 5 || (n < 30 && busy()); n++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 10)));
      await tester.pump(const Duration(milliseconds: 400));
    }
  }

  Future<void> tap(Object what) async {
    final found = what is Finder ? what : find.text(what as String);
    await tester.ensureVisible(found.first);
    await tester.pump();
    await tester.tap(found.first);
    await settle();
  }

  /// Ends the app, and with it the timers of the engine.
  Future<void> close() async {
    await tester.pumpWidget(const SizedBox());
    site.dispose();
    await tester.pump(const Duration(minutes: 1));
  }
}

/// The day on which the sample was made, at ten in the morning in Dhaka.
Future<void> onSampleDay(Future<void> Function() body) {
  final day = DateTime.parse(readSample()['at'] as String);
  return withClock(Clock.fixed(DateTime.utc(day.year, day.month, day.day, 4)), body);
}
