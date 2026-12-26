import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';

import 'texts.g.dart' as words;
import 'util.dart';

part 'api.g.dart';

/// Why the server refused, in both languages. `NETWORK` means that nothing answered at all.
class ApiError implements Exception {
  const ApiError(this.code, {this.bn = '', this.en = '', this.details = const {}, this.status = 0, this.retryAfter});

  factory ApiError.network() => ApiError('NETWORK', bn: words.bn['app.no_network']!, en: words.en['app.no_network']!);

  factory ApiError.fromJson(Json json) => ApiError(
    json['code'] as String,
    bn: json['bn'] as String,
    en: json['en'] as String,
    details: json['details'] as Json,
  );

  final String code;
  final String bn;
  final String en;
  final Json details;
  final int status;
  final Duration? retryAfter;

  /// It may work by itself later, without anybody changing anything.
  bool get passing =>
      status >= 500 ||
      const {'NETWORK', 'RATE_LIMITED', 'REQUEST_IN_PROGRESS', 'MAINTENANCE', 'MAIN_SITE_SILENT'}.contains(code);

  /// The sign-in is over. Only the person can go on.
  bool get signedOut =>
      const {'UNAUTHENTICATED', 'SESSION_ENDED', 'TOKEN_REUSED', 'INVALID_GRANT', 'NO_COMPANY'}.contains(code);

  String text(String locale) => locale == 'en' ? en : bn;

  Json toJson() => {'code': code, 'bn': bn, 'en': en, 'details': details};

  @override
  String toString() => 'ApiError($code) $details';
}

/// A file that goes along with a form.
class Attachment {
  const Attachment(this.name, this.bytes);

  final String name;
  final Uint8List bytes;
}

/// Small secrets, in the keystore of the system.
abstract interface class Vault {
  Future<String?> read(String name);
  Future<void> write(String name, String? value);
}

/// The key pair of this installation. The private half never leaves the secure storage of the system.
abstract interface class DeviceKey {
  /// X then Y, 64 bytes in base64url.
  Future<String> public();

  /// ECDSA with SHA-256: r then s, 64 bytes in base64url.
  Future<String> sign(Uint8List message);

  Future<void> forget();
}

class Client with Api {
  Client({required this.base, required this.vault, required this.key, http.Client? http, this.alone})
    : _http = http ?? _slowNet();

  /// Such as https://geckox.net/construction-management
  final Uri base;
  final Vault vault;
  final DeviceKey key;
  final http.Client _http;

  /// Lets only one part of the app renew the tokens at a time, also across the background worker.
  Future<void> Function(Future<void> Function() work)? alone;

  static const _patience = Duration(seconds: 40);

  /// How far the clock of the phone is from the server's. Signed calls carry the time.
  Duration _skew = Duration.zero;
  Future<void>? _renewing;

  static http.Client _slowNet() => IOClient(HttpClient()..connectionTimeout = const Duration(seconds: 15));

  Uri address(String path, [Map<String, Object?> query = const {}]) {
    final values = {
      for (final MapEntry(:key, :value) in query.entries)
        if (value != null) key: '$value',
    };
    return base.replace(path: '${base.path}/api/v1$path', queryParameters: values.isEmpty ? null : values);
  }

  @override
  Future<T> call<T>(
    String method,
    String path,
    T Function(Object? data) read, {
    Json? body,
    Attachment? upload,
    Map<String, String> form = const {},
    Map<String, Object?> query = const {},
    String? key,
    bool open = false,
    bool signed = false,
  }) async {
    final (type, bytes) = upload != null
        ? _parts(upload, form)
        : ('application/json', body == null ? null : utf8.encode(jsonEncode(body)));
    final response = await _send(
      method,
      path,
      query: query,
      bytes: bytes,
      headers: {if (bytes != null) 'Content-Type': type, 'Idempotency-Key': ?key},
      open: open,
      signed: signed,
    );
    return read(_decode(response));
  }

  /// The edge between the parts is made from the file, so the same call sent twice is the same to the last byte.
  static (String, List<int>) _parts(Attachment file, Map<String, String> form) {
    final edge = 'part-${sha256Hex(file.bytes)}';
    final name = file.name.replaceAll(RegExp(r'["\r\n\\]'), '_');
    final bytes = BytesBuilder(copy: false);
    for (final MapEntry(:key, :value) in form.entries) {
      bytes.add(utf8.encode('--$edge\r\nContent-Disposition: form-data; name="$key"\r\n\r\n$value\r\n'));
    }
    bytes
      ..add(
        utf8.encode(
          '--$edge\r\nContent-Disposition: form-data; name="file"; filename="$name"\r\n'
          'Content-Type: application/octet-stream\r\n\r\n',
        ),
      )
      ..add(file.bytes)
      ..add(utf8.encode('\r\n--$edge--\r\n'));
    return ('multipart/form-data; boundary=$edge', bytes.takeBytes());
  }

  @override
  Future<Uint8List> file(String path, {Map<String, Object?> query = const {}}) async =>
      (await _send('GET', path, query: query)).bodyBytes;

  @override
  Future<Upload> part(String path, Uint8List bytes) async => Upload(
    _decode(
      await _send(
        'PUT',
        path,
        bytes: bytes,
        headers: {'Content-Type': 'application/octet-stream', 'X-Part-SHA256': sha256Hex(bytes)},
      ),
    ) as Json,
  );

  Object? _decode(http.Response response) {
    try {
      return (jsonDecode(utf8.decode(response.bodyBytes)) as Json)['data'];
    } on FormatException {
      // A hotel's or operator's own page came in between.
      throw ApiError.network();
    }
  }

  Future<http.Response> _send(
    String method,
    String path, {
    Map<String, Object?> query = const {},
    List<int>? bytes,
    Map<String, String> headers = const {},
    bool open = false,
    bool signed = false,
    bool again = false,
  }) async {
    final token = open ? null : await _access();
    final request = http.Request(method, address(path, query))
      ..headers.addAll({'Accept': 'application/json', if (token != null) 'Authorization': 'Bearer $token', ...headers})
      ..followRedirects = false;
    if (bytes != null) {
      request.bodyBytes = bytes;
    }
    if (signed) {
      request.headers.addAll(await _signature(path, bytes ?? const []));
    }
    final http.Response response;
    try {
      response = await http.Response.fromStream(await _http.send(request).timeout(_patience)).timeout(_patience);
    } on Exception catch (error) {
      if (error is SocketException ||
          error is http.ClientException ||
          error is TimeoutException ||
          error is HandshakeException) {
        throw ApiError.network();
      }
      rethrow;
    }
    if (response.headers['date'] case final String date) {
      try {
        _skew = HttpDate.parse(date).difference(DateTime.now().toUtc());
      } on Exception {
        // Not a date. The clock of the phone is used.
      }
    }
    if (response.statusCode >= 200 && response.statusCode < 300) {
      return response;
    }
    final error = _error(response);
    if (!again) {
      // A wrong clock is corrected with the server's, and a token that ended early is renewed. Once.
      if (signed && error.code == 'BAD_SIGNATURE') {
        return _send(method, path, query: query, bytes: bytes, headers: headers, open: open, signed: true, again: true);
      }
      if (!open && error.code == 'UNAUTHENTICATED') {
        await _renew(token);
        return _send(method, path, query: query, bytes: bytes, headers: headers, again: true);
      }
    }
    throw error;
  }

  ApiError _error(http.Response response) {
    final wait = int.tryParse(response.headers['retry-after'] ?? '');
    try {
      final error = (jsonDecode(utf8.decode(response.bodyBytes)) as Json)['error'] as Json;
      final details = error['details'];
      return ApiError(
        error['code'] as String,
        bn: error['message_bn'] as String,
        en: error['message'] as String,
        details: details is Json ? details : const {},
        status: response.statusCode,
        retryAfter: wait == null ? null : Duration(seconds: wait),
      );
    } on Object {
      return ApiError.network();
    }
  }

  Future<Map<String, String>> _signature(String path, List<int> body) async {
    final time = '${DateTime.now().add(_skew).millisecondsSinceEpoch ~/ 1000}';
    final nonce = base64Plain(randomBytes(18));
    final text = ['GXSL-APP-V1', path, time, nonce, sha256Hex(body)].join('\n');
    return {'X-App-Time': time, 'X-App-Nonce': nonce, 'X-App-Signature': await key.sign(utf8.encode(text))};
  }

  // ---- tokens

  Future<Json?> _tokens() async {
    final text = await vault.read('tokens');
    return text == null ? null : jsonDecode(text) as Json;
  }

  Future<bool> get signedIn async => await _tokens() != null;

  Future<void> keep(Tokens tokens) => vault.write(
    'tokens',
    jsonEncode({
      'access': tokens.accessToken,
      'until': DateTime.now().add(Duration(seconds: tokens.expiresIn - 60)).toIso8601String(),
      'refresh': tokens.refreshToken,
      'device': tokens.deviceId,
    }),
  );

  Future<void> forgetTokens() => vault.write('tokens', null);

  Future<String> _access() async {
    var tokens = await _tokens();
    if (tokens == null) {
      throw _over;
    }
    if (DateTime.parse(tokens['until'] as String).isBefore(DateTime.now())) {
      await _renew(tokens['access'] as String);
      tokens = await _tokens() ?? (throw _over);
    }
    return tokens['access'] as String;
  }

  static final _over = ApiError(
    'UNAUTHENTICATED',
    bn: words.bn['outbox.signed_out']!,
    en: words.en['outbox.signed_out']!,
    status: 401,
  );

  /// [old] is the access token that no longer works. Whoever renewed it first did it for everybody.
  Future<void> _renew(String? old) =>
      _renewing ??= (alone ?? (work) => work())(() => _renewNow(old)).whenComplete(() => _renewing = null);

  Future<void> _renewNow(String? old) async {
    final tokens = await _tokens() ?? (throw _over);
    if (tokens['access'] != old) {
      return;
    }
    // Kept before it is sent: when the answer is lost, the same attempt may ask again.
    if (tokens['attempt'] == null) {
      tokens['attempt'] = base64Plain(randomBytes(18));
      await vault.write('tokens', jsonEncode(tokens));
    }
    await keep(await refreshTokens({'refresh_token': tokens['refresh'], 'attempt': tokens['attempt']}));
  }
}
