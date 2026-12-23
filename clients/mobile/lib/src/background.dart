import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:sitelog_core/sitelog_core.dart';
import 'package:workmanager/workmanager.dart';

import 'phone.dart';
import 'site.dart';

const _task = 'net.geckox.sitelog.send';

/// Called by the system in an isolate of its own, when there is a network and the app is closed.
@pragma('vm:entry-point')
void sendInBackground() => Workmanager().executeTask((_, _) async {
  WidgetsFlutterBinding.ensureInitialized();
  final phone = RealPhone();
  final folder = Site.current(await phone.folder());
  if (folder == null) {
    return true;
  }
  final store = Store.open(folder);
  final engine = Engine(
    Client(base: siteAddress, vault: phone.vault, key: phone.key),
    store,
    net: phone.net,
    background: true,
  );
  try {
    // iOS gives about 30 seconds. What is not done then goes on the next time.
    await engine.run().timeout(Duration(seconds: Platform.isIOS ? 25 : 540), onTimeout: () {});
    return store.changes().every((change) => change.error != null);
  } finally {
    engine.dispose();
    store.close();
  }
});

Future<void> prepareBackground() => Workmanager().initialize(sendInBackground);

Future<void> scheduleSending({required bool wifiOnly}) async {
  final wait = Constraints(networkType: wifiOnly ? NetworkType.unmetered : NetworkType.connected);
  if (Platform.isIOS) {
    await Workmanager().registerProcessingTask(_task, _task, constraints: wait);
  } else {
    await Workmanager().registerOneOffTask(
      _task,
      _task,
      constraints: wait,
      existingWorkPolicy: ExistingWorkPolicy.replace,
      initialDelay: const Duration(seconds: 90),
      backoffPolicy: BackoffPolicy.exponential,
      backoffPolicyDelay: const Duration(seconds: 30),
    );
  }
}
