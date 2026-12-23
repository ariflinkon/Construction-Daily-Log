import 'dart:convert';

import 'package:crypto/crypto.dart';

import 'client.dart';
import 'util.dart';

/// The person stopped, or the browser came back with something else than an answer to this question.
class SignInStopped implements Exception {}

/// Opens an address in the browser of the system and gives back the address it returned to.
typedef Browser = Future<Uri> Function(Uri address, String scheme);

/// Sign-in with a code and PKCE. The person types the password at geckox.net, in the browser. The app never sees it.
class SignIn {
  const SignIn(this.client, this.browser, {required this.clientId, required this.redirect});

  final Client client;
  final Browser browser;
  final String clientId;
  final String redirect;

  Future<void> run({required String platform, required String device, required String version}) async {
    final verifier = base64Plain(randomBytes(48));
    final state = base64Plain(randomBytes(24));
    final back = await browser(
      client.base.replace(
        path: '${client.base.path}/app/authorize',
        queryParameters: {
          'response_type': 'code',
          'client_id': clientId,
          'redirect_uri': redirect,
          'code_challenge': base64Plain(sha256.convert(ascii.encode(verifier)).bytes),
          'code_challenge_method': 'S256',
          'state': state,
        },
      ),
      Uri.parse(redirect).scheme,
    );
    final code = back.queryParameters['code'];
    if (code == null || back.queryParameters['state'] != state) {
      throw SignInStopped();
    }
    await client.keep(
      await client.createTokens({
        'client_id': clientId,
        'code': code,
        'code_verifier': verifier,
        'redirect_uri': redirect,
        'device': {
          'public_key': await client.key.public(),
          'platform': platform,
          'name': device,
          'app_version': version,
        },
      }),
    );
  }
}
