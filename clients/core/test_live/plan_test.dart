import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_core/sitelog_core.dart';

import 'backend.dart';

final today = dayOf(DateTime.now());
String daysAgo(int days) => dayOf(DateTime.now().subtract(Duration(days: days)));

const poured = {'activity': 'কলাম ঢালাই', 'quantity': 5, 'unit': 'nos'};

void main() {
  setUpAll(startBackend);

  /// A log that is written by hand and has arrived.
  Future<String> written(Phone phone, {String? date}) async {
    final id = phone.work.createByHand(
      phone.project,
      date: date ?? today,
      language: 'bn',
      note: 'আজ কলাম ঢালাই হয়েছে।',
    );
    await phone.until(() => phone.store.changes().isEmpty);
    phone.work.addRow(phone.log(id), 'work_done', {...poured});
    await phone.until(() => phone.store.changes().isEmpty);
    return id;
  }

  test('an expired plan reads but does not write, and goes on after it was renewed', () async {
    final who = person();
    final phone = await Phone.signIn(who);
    final id = await written(phone);
    final now = DateTime.now().millisecondsSinceEpoch ~/ 1000;
    final paid = who['access'] as Json;
    await tellSite({
      ...who,
      'access': {...paid, 'active': false, 'status': 'expired', 'ends_at': now - 90 * 86400},
    });
    await phone.until(() => phone.store.me!.access.state == 'read_only');
    phone.work.editRow(phone.log(id), phone.log(id).items.workDone.first.json, {'quantity': 6});
    await phone.sync();
    expect(phone.store.changes().single.error!.code, 'READ_ONLY');
    expect(phone.log(id).items.workDone.first.data.quantity, 6);
    await tellSite(who);
    await phone.until(() => phone.store.changes().isEmpty);
  });
}
