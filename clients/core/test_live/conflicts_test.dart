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

  test('two phones change different fields: both stay', () async {
    final who = person();
    final one = await Phone.signIn(who);
    final id = await written(one);
    final two = await Phone.signIn(who, id);
    final row = two.log(id).items.workDone.first.json;
    one.air.off = two.air.off = true;
    one.work.editRow(one.log(id), one.log(id).items.workDone.first.json, {...poured, 'quantity': 6});
    two.work.editRow(two.log(id), row, {...poured, 'location': 'গ্রিড এ'});
    two.work.patch(two.log(id), {'weather_note': 'গরম'});
    one.air.off = false;
    await one.until(() => one.store.changes().isEmpty);
    two.air.off = false;
    await two.until(() => two.store.changes().isEmpty);
    await one.until(() => one.log(id).weatherNote != null);
    for (final phone in [one, two]) {
      final data = phone.log(id).items.workDone.first.data;
      expect((data.quantity, data.location, phone.log(id).weatherNote), (6, 'গ্রিড এ', 'গরম'));
    }
  });

  test('two phones change the same field: both versions stay until the person chooses', () async {
    final who = person();
    final one = await Phone.signIn(who);
    final id = await written(one);
    final two = await Phone.signIn(who, id);
    final three = await Phone.signIn(who, id);
    for (final phone in [two, three]) {
      phone.air.off = true;
      phone.work.editRow(phone.log(id), phone.log(id).items.workDone.first.json, {...poured, 'quantity': 7});
    }
    one.work.editRow(one.log(id), one.log(id).items.workDone.first.json, {...poured, 'quantity': 6});
    await one.until(() => one.store.changes().isEmpty);
    for (final phone in [two, three]) {
      phone.air.off = false;
      await phone.until(() => phone.store.changes().single.error != null);
      final change = phone.store.changes().single;
      expect(change.error!.code, 'CONFLICT');
      expect(((change.error!.details['current'] as Json)['data'] as Json)['quantity'], 6);
      expect(phone.log(id).items.workDone.first.data.quantity, 7);
      expect(phone.store.lines().single.stopped, isTrue);
    }
    three.engine.keepTheirs(three.store.changes().single);
    await three.until(() => three.store.changes().isEmpty);
    expect(three.log(id).items.workDone.first.data.quantity, 6);
    two.engine.keepMine(two.store.changes().single);
    await two.until(() => two.store.changes().isEmpty);
    await one.until(() => one.log(id).items.workDone.first.data.quantity == 7);
  });

  test('an approval of something else than what was seen is asked again', () async {
    final who = person();
    final one = await Phone.signIn(who);
    final id = await written(one);
    final two = await Phone.signIn(who, id);
    two.air.off = true;
    two.work.approve(two.log(id));
    one.work.editRow(one.log(id), one.log(id).items.workDone.first.json, {'quantity': 6});
    await one.until(() => one.store.changes().isEmpty);
    two.air.off = false;
    await two.sync();
    expect(two.store.changes().single.error!.code, 'CONFLICT');
    await one.sync();
    expect(one.log(id).status, 'review');
    two.engine.keepMine(two.store.changes().single);
    await two.until(() => two.store.changes().isEmpty);
    expect(two.log(id).status, 'approved');
    // The other phone wanted the same a moment later.
    one.work.approve(one.log(id));
    await one.until(() => one.store.changes().isEmpty);
    expect(one.log(id).status, 'approved');
  });

  test('a day that has a log already: what was captured goes into that log', () async {
    final who = person();
    final one = await Phone.signIn(who);
    final two = await Phone.signIn(who);
    two.air.off = true;
    final mine = two.work.finish(
      two.capture(),
      project: two.project,
      date: today,
      language: 'bn',
      note: 'দ্বিতীয় নোট',
      process: false,
    );
    final id = await written(one);
    two.air.off = false;
    await two.sync();
    final create = two.store.changes().first;
    expect((create.error!.code, create.error!.details['log_id']), ('LOG_EXISTS', id));
    two.engine.addToExisting(create);
    await two.until(() => two.store.changes().isEmpty);
    final log = two.log(id);
    expect((log.photos.length, log.voiceNotes.length), (1, 1));
    expect(log.captureNotes, contains('দ্বিতীয় নোট'));
    expect(two.store.log(mine), isNull);
  });

  test('an approved log cannot be deleted: it comes back with the reason', () async {
    final who = person();
    final one = await Phone.signIn(who);
    final id = await written(one);
    final two = await Phone.signIn(who, id);
    two.air.off = true;
    two.work.delete(id);
    one.work.approve(one.log(id));
    await one.until(() => one.store.changes().isEmpty);
    two.air.off = false;
    await two.until(() => two.store.changes().isEmpty);
    expect(two.log(id).status, 'approved');
    expect(two.store.fact('note:$id'), isNotNull);
  });
}
