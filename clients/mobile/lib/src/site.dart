import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:clock/clock.dart';
import 'package:flutter/widgets.dart';
import 'package:path/path.dart' as p;
import 'package:sitelog_core/sitelog_core.dart';
import 'package:sitelog_device/sitelog_device.dart';

import 'phone.dart';
import 'recorder.dart';

/// Only a test build goes anywhere else.
final siteAddress = Uri.parse(
  const String.fromEnvironment('SITELOG_URL', defaultValue: 'https://geckox.net/construction-management'),
);

Client _realClient(Uri base, Vault vault, DeviceKey key) => Client(base: base, vault: vault, key: key);

enum Stage { starting, signIn, ready }

/// Who is signed in on this phone, their copy of the logs, and everything the screens share.
class Site extends ChangeNotifier with WidgetsBindingObserver {
  Site(this.phone, {Uri? address, this.newClient = _realClient}) : address = address ?? siteAddress;

  final Phone phone;
  final Uri address;
  final Client Function(Uri base, Vault vault, DeviceKey key) newClient;

  Stage stage = Stage.starting;
  late AppInfo info;
  late Directory _root;
  Client? _client;
  Store? _store;
  Engine? _engine;
  Recorder? _recorder;
  StreamSubscription<void>? _net;

  Client get client => _client!;
  Store get store => _store!;
  Engine get engine => _engine!;
  Recorder get recorder => _recorder!;
  Work get work => Work(store, engine);
  Works? _works;

  /// Money, people, store, contracts and papers.
  Works get works => _works!;

  /// What the AI may do for this company: "full", "text" (only read a typed note) or "none".
  String get ai => me?.access.ai ?? 'none';

  /// Recordings are of use only when the AI hears them.
  bool get hears => ai == 'full';

  /// Is there something that the AI can read?
  bool reads({required bool media, required bool note}) => hears ? media || note : ai == 'text' && note;

  // ---- what the person chose

  Json _choices = {};
  File get _file => File(p.join(_root.path, 'choices.json'));

  void _choose(String name, Object? value) {
    _choices[name] = value;
    _file.writeAsStringSync(jsonEncode(_choices));
    notifyListeners();
  }

  /// Bangla unless they say otherwise, also before anybody signed in.
  Texts get texts {
    final user = _store?.me?.user;
    final locale = user?.locale ?? _choices['locale'] as String? ?? 'bn';
    return Texts(locale, user?.digits ?? locale);
  }

  String get theme => _choices['theme'] as String? ?? 'system';
  set theme(String value) => _choose('theme', value);

  void setLocale(String locale) {
    _choose('locale', locale);
    if (stage == Stage.ready) {
      work.settings({'locale': locale});
    }
  }

  // ---- signing in and out

  /// The folder of whoever is signed in. The background worker looks here too.
  static Directory? current(Directory root) {
    final file = File(p.join(root.path, 'choices.json'));
    final name = file.existsSync() ? (jsonDecode(file.readAsStringSync()) as Json)['folder'] as String? : null;
    return name == null ? null : Directory(p.join(root.path, name));
  }

  Future<void> start() async {
    info = await phone.info();
    _root = await phone.folder();
    if (_file.existsSync()) {
      _choices = jsonDecode(_file.readAsStringSync()) as Json;
    }
    final folder = current(_root);
    if (folder == null) {
      // An iPhone keeps the keychain when an app is deleted. A new installation starts empty.
      await phone.vault.write('tokens', null);
      stage = Stage.signIn;
    } else {
      _open(folder);
    }
    WidgetsBinding.instance.addObserver(this);
    _net = phone.netChanges.listen((_) => _engine?.run());
    notifyListeners();
  }

  Client _newClient() => newClient(address, phone.vault, phone.key);

  void _open(Directory folder) {
    final store = _store = Store.open(folder);
    mendRecordings(store);
    final engine = _engine = Engine(_client = _newClient(), store, net: phone.net);
    _works = Works(_client!, store, engine, () => texts.locale);
    final upload = store.config?.upload;
    _recorder = Recorder(
      phone.mic,
      store,
      longest: Duration(seconds: upload?.voiceSeconds ?? 300),
      most: upload?.voiceNotesPerLog ?? 20,
    );
    store.addListener(notifyListeners);
    engine.addListener(notifyListeners);
    stage = Stage.ready;
    unawaited(engine.run());
    unawaited(checkRelease());
  }

  void _close() {
    _engine?.dispose();
    _recorder?.dispose();
    _engine = null;
    _works = null;
    _recorder = null;
    _client = null;
    _store = null;
  }

  /// Throws SignInStopped or ApiError.
  Future<void> signIn() async {
    final client = _newClient();
    await SignIn(
      client,
      phone.browse,
      clientId: 'net.geckox.sitelog',
      redirect: 'net.geckox.sitelog://auth',
    ).run(platform: info.platform, device: info.device, version: info.version);
    final me = await client.me();
    final before = _store;
    final folder = '${me.user.id}_${me.company.id}';
    if (before != null && p.basename(before.folder.path) != folder) {
      // Somebody else. What the first person did not send stays for them, the rest goes.
      final left = before.unsent;
      _close();
      if (left.logs + left.open + left.papers == 0) {
        before.erase();
      } else {
        before.close();
      }
    } else if (before != null) {
      _close();
      before.close();
    }
    final store = Store.open(Directory(p.join(_root.path, folder)))
      ..setFact('me', jsonEncode(me.json))
      ..close();
    _choose('folder', folder);
    _open(store.folder);
    notifyListeners();
  }

  /// Frees the place of this phone and leaves nothing of the company on it. False when the server could not be told.
  Future<bool> signOut({bool anyway = false}) async {
    await recorder.stop();
    try {
      await client.signOut();
    } on ApiError catch (error) {
      if (!error.signedOut && !anyway) {
        return false;
      }
    }
    final store = this.store;
    _close();
    await phone.vault.write('tokens', null);
    await phone.key.forget();
    store.erase();
    stage = Stage.signIn;
    _choose('folder', null);
    return true;
  }

  // ---- what is allowed now

  Me? get me => _store?.me;
  MeCompanyRights? get rights => me?.company.rights;
  bool get running => Engine.writable(me);

  AppRelease? get release {
    final json = _store?.jsonFact('release');
    // It was asked for another version of the app.
    return json == null || json['build'] != info.build ? null : AppRelease(json);
  }

  bool get tooOld => release?.update == 'required';
  bool get writes => running && !tooOld && (rights?.logsWrite ?? false);
  bool get approves => running && !tooOld && (rights?.logsApprove ?? false);

  /// May this person add a record of a kind? The server decides; this only hides a button that would be refused.
  bool adds(Kind kind) => running && !tooOld && kind.write && works.has(kind.name);

  Future<void> checkRelease() async {
    final store = _store, client = _client;
    try {
      final release = await client!.appRelease(platform: info.platform, build: info.build);
      if (store == _store) {
        store!.setFact('release', jsonEncode({...release.json, 'build': info.build}));
      }
    } on ApiError {
      // Asked again at the next start.
    }
  }

  // ---- coming and going

  DateTime _left = clock.now();

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final store = _store;
    if (store == null) {
      return;
    }
    if (state == AppLifecycleState.resumed) {
      store.look();
      unawaited(engine.run());
      if (clock.now().difference(_left).inHours >= 6) {
        unawaited(checkRelease());
      }
    } else if (state == AppLifecycleState.paused) {
      _left = clock.now();
      if (store.changes().any((change) => change.error == null) || store.papers().any((one) => one.error == null)) {
        unawaited(phone.sendLater(wifiOnly: store.fact('wifi_only') == '1'));
      }
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    unawaited(_net?.cancel());
    final store = _store;
    _close();
    store?.close();
    super.dispose();
  }

  static Site of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<SiteScope>()!.notifier!;

  /// Without listening, for what happens after a tap.
  static Site read(BuildContext context) => context.getInheritedWidgetOfExactType<SiteScope>()!.notifier!;
}

class SiteScope extends InheritedNotifier<Site> {
  const SiteScope({required Site site, required super.child, super.key}) : super(notifier: site);
}
