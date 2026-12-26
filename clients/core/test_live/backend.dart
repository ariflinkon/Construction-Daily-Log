import 'dart:convert';
import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:crypto/crypto.dart' show Hmac, sha256;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';
import 'package:pointycastle/export.dart';
import 'package:sitelog_core/sitelog_core.dart';

final port = int.parse(Platform.environment['SITELOG_PORT'] ?? '8323');
final base = Uri.parse('http://127.0.0.1:$port/construction-management');

/// The backend is started once, before the tests: node clients/tool/backend.mjs
Future<void> startBackend() async {
  HttpOverrides.global = null;
  expect(await _up(), isTrue, reason: 'Start it first: node clients/tool/backend.mjs $port');
}

Future<bool> _up() async {
  try {
    return (await http.get(base.replace(path: '/construction-management/up'))).statusCode == 200;
  } on Exception {
    return false;
  }
}

class MemoryVault implements Vault {
  final Map<String, String> values = {};

  @override
  Future<String?> read(String name) async => values[name];

  @override
  Future<void> write(String name, String? value) async => value == null ? values.remove(name) : values[name] = value;
}

/// The same signature as the keystore of a phone makes.
class SoftKey implements DeviceKey {
  SoftKey() {
    final random = FortunaRandom()..seed(KeyParameter(randomBytes(32)));
    final pair = (ECKeyGenerator()..init(ParametersWithRandom(ECKeyGeneratorParameters(_curve), random)))
        .generateKeyPair();
    _private = pair.privateKey;
    _public = pair.publicKey;
  }

  static final _curve = ECCurve_secp256r1();
  late final ECPrivateKey _private;
  late final ECPublicKey _public;

  @override
  Future<String> public() async => base64Plain(_public.Q!.getEncoded(false).sublist(1));

  @override
  Future<String> sign(Uint8List message) async {
    final signer = ECDSASigner(SHA256Digest())
      ..init(
        true,
        ParametersWithRandom(
          PrivateKeyParameter<ECPrivateKey>(_private),
          FortunaRandom()..seed(KeyParameter(randomBytes(32))),
        ),
      );
    final signature = signer.generateSignature(message) as ECSignature;
    Uint8List fixed(BigInt number) =>
        Uint8List.fromList([for (var n = 31; n >= 0; n--) (number >> (8 * n) & BigInt.from(255)).toInt()]);
    return base64Plain([...fixed(signature.r), ...fixed(signature.s)]);
  }

  @override
  Future<void> forget() async {}
}

/// Every phone and browser has an address of its own, because the server counts sign-ins for each address.
http.Client _own() {
  final from = InternetAddress(
    '127.${1 + Random().nextInt(250)}.${Random().nextInt(250)}.${1 + Random().nextInt(250)}',
  );
  return IOClient(
    HttpClient()..connectionFactory = (uri, _, _) => Socket.startConnect(uri.host, uri.port, sourceAddress: from),
  );
}

/// The path and the questions in order, such as /records?kind=expense.
String asked(Uri address) {
  final about = address.queryParameters.entries.toList()..sort((a, b) => a.key.compareTo(b.key));
  return [
    address.path.split('/api/v1').last,
    [for (final MapEntry(:key, :value) in about) '$key=$value'].join('&'),
  ].where((one) => one.isNotEmpty).join('?');
}

/// A network that can be gone, or lose answers after the server did its work.
class Air extends http.BaseClient {
  final _inner = _own();
  bool off = false;

  /// Which part of the answers gets lost.
  double loses = 0;

  /// What was asked and answered, for somebody who wants to keep it.
  Map<String, Object?>? heard;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    if (off) {
      throw const SocketException('No network');
    }
    final answer = await _inner.send(request);
    if (Random().nextDouble() < loses) {
      await answer.stream.drain<void>();
      throw const SocketException('Lost');
    }
    if (heard != null && request.method == 'GET' && answer.statusCode == 200) {
      final bytes = await answer.stream.toBytes();
      if (answer.headers['content-type']?.startsWith('application/json') ?? false) {
        heard![asked(request.url)] = (jsonDecode(utf8.decode(bytes)) as Json)['data'];
      }
      return http.StreamedResponse(Stream.value(bytes), answer.statusCode, headers: answer.headers);
    }
    return answer;
  }
}

/// The browser of the system: cookies, forms, and nothing else.
class WebBrowser {
  WebBrowser(this.person);

  final Json person;
  final _http = _own();
  final Map<String, String> _cookies = {};

  Future<http.Response> _go(String method, Uri address, [Json? form]) async {
    final request = http.Request(method, address)
      ..followRedirects = false
      ..headers['Cookie'] = [for (final MapEntry(:key, :value) in _cookies.entries) '$key=$value'].join('; ');
    if (form != null) {
      request
        ..headers['Content-Type'] = 'application/json'
        ..headers['Accept'] = 'text/html'
        ..headers['X-XSRF-TOKEN'] = Uri.decodeComponent(_cookies['XSRF-TOKEN'] ?? '')
        ..body = jsonEncode(form);
    }
    final response = await http.Response.fromStream(await _http.send(request));
    for (final cookie in response.headersSplitValues['set-cookie'] ?? const <String>[]) {
      final pair = cookie.split(';').first;
      _cookies[pair.substring(0, pair.indexOf('='))] = pair.substring(pair.indexOf('=') + 1);
    }
    final next = response.headers['location'];
    if (next != null && next.startsWith('http')) {
      return _go('GET', Uri.parse(next));
    }
    return response;
  }

  Future<Uri> open(Uri address, String scheme) async {
    await http.post(Uri.parse('http://127.0.0.1:${port + 1}/test/account'), body: jsonEncode(person));
    _cookies['test_person'] = '${(person['user'] as Json)['id']}';
    await _go('GET', base.replace(path: '/construction-management/login'));
    // The first questions are asked by geckox.net. Asked again, nothing happens.
    await fromSite('/site/setup/save', {
      ...person,
      'locale': 'bn',
      'answers': {'company': 'মেসার্স নির্মাণ ট্রেডার্স', 'project': 'গ্রিন হাউজ ভবন', 'report_language': 'bn'},
    });
    final page = await _go('GET', address);
    expect(page.statusCode, 200, reason: page.body.substring(0, min(400, page.body.length)));
    final company = RegExp('"current":"([0-9a-f-]{36})"').firstMatch(page.body.replaceAll('&quot;', '"'))![1]!;
    final answer = await _go('POST', address.replace(queryParameters: {}), {
      ...address.queryParameters,
      'company': company,
    });
    return Uri.parse(answer.headers['location']!);
  }
}

int _last = Random().nextInt(100000000) * 10;

Json person({Json access = const {}, Json limits = const {}}) {
  final now = DateTime.now().millisecondsSinceEpoch ~/ 1000;
  final id = ++_last;
  return {
    'user': {
      'id': id,
      'name': 'রাকিব হাসান',
      'email': 'person$id@example.com',
      'phone': null,
      'email_verified': true,
      'admin': false,
      'locale': 'bn',
    },
    'access': {
      'license': 'GX-APP-$id',
      'plan': 'pro',
      'plan_name': 'Pro',
      'trial': false,
      'active': true,
      'status': 'active',
      'starts_at': now - 86400,
      'ends_at': now + 20 * 86400,
      'grace_until': null,
      ...access,
      'entitlements': {
        'max_users': 10,
        'max_projects': 15,
        'ai_logs_month': 300,
        'voice_minutes_month': 900,
        'trial_ai_logs': 15,
        'trial_voice_minutes': 60,
        'max_photos_per_log': 30,
        'storage_gb': 25,
        'max_mobile_devices': 10,
        'max_desktop_devices': 2,
        'platforms': ['web', 'android', 'ios', 'windows', 'macos'],
        'summary_reports': true,
        'hide_geckox_mark': false,
        ...limits,
      },
    },
  };
}

/// The owner bought something or a plan ended: geckox.net knows it and says so, signed.
Future<void> tellSite(Json person) async {
  await http.post(Uri.parse('http://127.0.0.1:${port + 1}/test/account'), body: jsonEncode(person));
  await fromSite('/site/access-changed', {'user': (person['user'] as Json)['id']});
}

/// A call of geckox.net to the server, signed as the real ones are.
Future<void> fromSite(String path, Json data) async {
  final body = jsonEncode(data);
  final time = '${DateTime.now().millisecondsSinceEpoch ~/ 1000}';
  final text = ['site-to-tool', path, time, sha256Hex(utf8.encode(body))].join('\n');
  final answer = await http.post(
    base.replace(path: '/construction-management$path'),
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-GX-Timestamp': time,
      'X-GX-Signature': '${Hmac(sha256, utf8.encode('e2e-secret')).convert(utf8.encode(text))}',
    },
    body: body,
  );
  expect(answer.statusCode, 200, reason: answer.body);
}

/// One phone of one person.
class Phone {
  Phone._(this.who, this.folder);

  static Future<Phone> signIn([Json? who, String? log]) async {
    final phone = Phone._(who ?? person(), Directory.systemTemp.createTempSync('sitelog'));
    addTearDown(phone._end);
    final client = phone._client();
    await SignIn(
      client,
      WebBrowser(phone.who).open,
      clientId: 'net.geckox.sitelog',
      redirect: 'net.geckox.sitelog://auth',
    ).run(platform: 'android', device: 'Test phone', version: '1.0.0');
    phone._start();
    await phone.until(() => phone.store.projects().isNotEmpty && (log == null || phone.store.log(log) != null));
    return phone;
  }

  final Json who;
  final Directory folder;
  final vault = MemoryVault();
  final key = SoftKey();
  final air = Air();
  late Client client;
  late Store store;
  late Engine engine;
  late Work work;
  Net net = Net.free;

  Client _client() => client = Client(base: base, vault: vault, key: key, http: air);

  bool _started = false;

  void _start() {
    _started = true;
    store = Store.open(folder);
    engine = Engine(_client(), store, net: () async => net);
    work = Work(store, engine);
  }

  /// The system ended the app, or the battery was empty.
  void restart() {
    engine.dispose();
    store.close();
    _start();
  }

  void _end() {
    if (!_started) {
      return;
    }
    engine.dispose();
    store.erase();
  }

  Project get project => store.projects().first;

  Future<void> sync() async {
    await engine.run();
    await engine.run();
  }

  Log log(String id) => store.log(id)!;

  /// Works on until it is so.
  Future<void> until(bool Function() what, {int seconds = 15}) async {
    for (final end = DateTime.now().add(Duration(seconds: seconds)); !what();) {
      if (DateTime.now().isAfter(end)) {
        fail(
          'Not in $seconds s. Waiting: ${[for (final one in store.changes()) '${one.kind} ${one.error == null ? '' : jsonEncode(one.error)}']}, offline: ${engine.offline}, signed out: ${engine.signedOut}',
        );
      }
      await engine.run();
      await Future<void>.delayed(const Duration(milliseconds: 200));
    }
  }

  /// A recording and a photo, as the capture screen keeps them.
  String capture({int voices = 1, int photos = 1}) {
    final id = newId();
    store.putCapture({'id': id});
    for (var n = 0; n < voices + photos; n++) {
      final media = newId();
      final kind = n < voices ? 'voice' : 'photo';
      final path = 'media/$media.${n < voices ? 'aac' : 'jpg'}';
      final bytes = n < voices ? File('test/five_seconds.aac').readAsBytesSync() : picture;
      store.file(path).writeAsBytesSync(bytes);
      store.addMedia(id: media, log: id, kind: kind, path: path, at: DateTime.now(), ms: 5000, bytes: bytes.length);
    }
    return id;
  }
}

final picture = File('test/picture.jpg').readAsBytesSync();

/// One record of every kind for the company of this phone, through the API with its own token. Gives the ids by kind.
Future<Json> fillWorks(Phone phone, Project project) async {
  await phone.client.me();
  final access = (jsonDecode(phone.vault.values['tokens']!) as Json)['access'] as String;
  final me = (await phone.client.members()).members.first.id;
  final made = await Process.run('node', ['../tool/fill.mjs', '$port', access, project.id, me]);
  expect(made.exitCode, 0, reason: '${made.stderr}');
  return jsonDecode('${made.stdout}'.trim().split('\n').last) as Json;
}
