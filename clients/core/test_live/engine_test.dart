import 'dart:io';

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

  test('signs in, and the first copy has the project, the person and the rules', () async {
    final phone = await Phone.signIn();
    expect(phone.project.nameBn, 'গ্রিন হাউজ ভবন');
    expect(phone.store.me!.user.name, 'রাকিব হাসান');
    expect(phone.store.config!.upload.voiceSeconds, 300);
    expect(phone.engine.offline, isFalse);
  });

  test('a day captured without a network, through a restart, arrives and becomes a draft', () async {
    final phone = await Phone.signIn();
    phone.air.off = true;
    phone.work.settings({'ai_consent': true});
    final id = phone.work.finish(
      phone.capture(),
      project: phone.project,
      date: today,
      language: 'bn',
      note: 'বৃষ্টি হয়নি।',
    );
    await phone.sync();
    expect(phone.engine.offline, isTrue);
    expect(phone.log(id).status, 'draft');
    phone.restart();
    expect(phone.store.unsent, (logs: 1, voices: 1, photos: 1, papers: 0, open: 0));

    phone.air.off = false;
    await phone.until(() => phone.log(id).status == 'review');
    final log = phone.log(id);
    expect(log.captureNotes, 'বৃষ্টি হয়নি।');
    expect(log.voiceNotes, hasLength(1));
    expect(log.photos, hasLength(1));
    expect(phone.store.unsent, (logs: 0, voices: 0, photos: 0, papers: 0, open: 0));
    // The photo stays here as the server's own.
    expect(phone.store.file('kept/${log.photos.first.id}.jpg').existsSync(), isTrue);
    expect(Directory('${phone.folder.path}/media').listSync(), isEmpty);
  });

  test('a package without the voice AI has its note read, or typed by hand', () async {
    final who = person();
    (who['access'] as Json)['plan'] = 'starter';
    final phone = await Phone.signIn(who);
    expect(phone.store.me!.access.ai, 'text');
    phone.work.agree(free: false);
    final read = phone.work.finish(
      phone.capture(),
      project: phone.project,
      date: today,
      note: 'আজ ৫টি কলামের শাটারিং হয়েছে।',
    );
    await phone.until(() => phone.store.changes().isEmpty && phone.log(read).status == 'review');
    expect(phone.log(read).processCount, 1);
    final typed = phone.work.finish(
      phone.capture(photos: 1),
      project: phone.project,
      date: today,
      shift: 'night',
      language: 'bn',
      note: 'রাতে কিউরিং চলেছে।',
      write: true,
    );
    // Without waiting it looks as it will on the server.
    final here = phone.log(typed);
    await phone.until(() => phone.store.changes().isEmpty);
    final there = phone.log(typed);
    expect((here.status, here.summaryBn), ('review', 'রাতে কিউরিং চলেছে।'));
    expect((there.status, there.summaryBn, there.processCount), ('review', 'রাতে কিউরিং চলেছে।', 0));
    expect(there.photos, hasLength(1));
  });

  test('lost answers make nothing twice', () async {
    final phone = await Phone.signIn();
    phone.air.loses = 0.3;
    phone.work.settings({'ai_consent': true});
    final id = phone.work.finish(
      phone.capture(voices: 2, photos: 2),
      project: phone.project,
      date: today,
      language: 'bn',
      process: false,
    );
    for (var n = 0; n < 4; n++) {
      phone.work.addRow(phone.log(id), 'work_done', {...poured, 'quantity': n + 1});
    }
    await phone.until(() => phone.store.changes().isEmpty);
    phone.air.loses = 0;
    await phone.sync();
    final log = phone.log(id);
    expect(log.voiceNotes, hasLength(2));
    expect(log.photos, hasLength(2));
    expect([for (final row in log.items.workDone) row.data.quantity], [1, 2, 3, 4]);
    expect(phone.store.lines(), hasLength(1));
  });

  test('a lost answer to the token renewal does not end the sign-in', () async {
    final phone = await Phone.signIn();
    final tokens = phone.vault.values['tokens']!;
    phone.vault.values['tokens'] = tokens.replaceFirst(RegExp('"until":"[^"]*"'), '"until":"2020-01-01T00:00:00.000"');
    phone.air.loses = 1;
    await phone.engine.run();
    expect(phone.engine.offline, isTrue);
    phone.air.loses = 0;
    await phone.sync();
    expect(phone.engine.signedOut, isFalse);
    expect(phone.vault.values['tokens'], isNot(tokens));
  });

  test('many edits of one row, made without a network, are sent one after the other', () async {
    final phone = await Phone.signIn();
    final id = await written(phone);
    phone.air.off = true;
    for (var n = 1; n <= 5; n++) {
      phone.work.editRow(phone.log(id), phone.log(id).items.workDone.first.json, {'quantity': 10 + n});
    }
    phone.work.patch(phone.log(id), {'weather_note': 'মেঘলা'});
    phone.work.patch(phone.log(id), {'weather_note': 'রোদ'});
    phone.work.submit(phone.log(id));
    expect(phone.log(id).status, 'pending_approval');
    phone.air.off = false;
    await phone.until(() => phone.store.changes().isEmpty);
    final log = phone.log(id);
    expect((log.items.workDone.first.data.quantity, log.weatherNote, log.status), (15, 'রোদ', 'pending_approval'));
  });

  test('a new row is changed and deleted before the server knows it', () async {
    final phone = await Phone.signIn();
    phone.air.off = true;
    final id = phone.work.createByHand(phone.project, date: today, language: 'bn');
    phone.work.addRow(phone.log(id), 'work_done', {...poured});
    phone.work.addRow(phone.log(id), 'work_done', {'activity': 'ভুল'});
    phone.work.editRow(phone.log(id), phone.log(id).items.workDone.first.json, {'quantity': 9});
    phone.work.deleteRow(phone.log(id), phone.log(id).items.workDone.last.id);
    phone.air.off = false;
    await phone.until(() => phone.store.changes().isEmpty);
    expect([for (final row in phone.log(id).items.workDone) row.data.quantity], [9]);
  });

  test('deleted here and gone there; deleted before it was ever sent', () async {
    final phone = await Phone.signIn();
    final id = await written(phone);
    phone.work.delete(id);
    expect(phone.store.log(id), isNull);
    await phone.until(() => phone.store.changes().isEmpty);
    phone.air.off = true;
    final never = phone.work.finish(phone.capture(), project: phone.project, date: today, language: 'bn');
    phone.work.delete(never);
    expect(phone.store.unsent, (logs: 0, voices: 0, photos: 0, papers: 0, open: 0));
    phone.air.off = false;
    await phone.sync();
    expect([for (final line in phone.store.lines()) (line.json)], isEmpty);
  });

  test('a day without work', () async {
    final phone = await Phone.signIn();
    final id = phone.work.createByHand(
      phone.project,
      date: daysAgo(1),
      language: 'bn',
      noWork: 'weather',
      note: 'সারাদিন বৃষ্টি',
    );
    await phone.until(() => phone.store.changes().isEmpty);
    expect((phone.log(id).logType, phone.log(id).noWorkReason, phone.log(id).status), ('no_work', 'weather', 'review'));
  });

  test('recordings wait for Wi-Fi when the person wants that, text does not', () async {
    final phone = await Phone.signIn();
    phone.store.setFact('wifi_only', '1');
    phone.net = Net.metered;
    final id = phone.work.finish(phone.capture(), project: phone.project, date: today, language: 'bn', process: false);
    final hand = phone.work.createByHand(phone.project, date: daysAgo(1), language: 'bn');
    await phone.sync();
    expect(phone.engine.waitsForWifi, isTrue);
    expect(phone.store.changes(hand), isEmpty);
    expect(phone.store.changes(id), hasLength(3));
    phone.net = Net.free;
    await phone.until(() => phone.store.changes().isEmpty);
    expect(phone.engine.waitsForWifi, isFalse);
  });

  test('the background worker and the app never send at the same time', () async {
    final phone = await Phone.signIn();
    final other = Store.open(phone.folder);
    final worker = Engine(
      Client(base: base, vault: phone.vault, key: phone.key),
      other,
      net: () async => Net.free,
      background: true,
    );
    final id = phone.work.finish(
      phone.capture(voices: 2, photos: 3),
      project: phone.project,
      date: today,
      language: 'bn',
      process: false,
    );
    await Future.wait([phone.engine.run(), worker.run(), phone.engine.run(), worker.run()]);
    await phone.until(() => phone.store.changes().isEmpty);
    expect((phone.log(id).voiceNotes.length, phone.log(id).photos.length), (2, 3));
    worker.dispose();
    other.close();
  });

  test('signing out ends the session on the server', () async {
    final phone = await Phone.signIn();
    await phone.client.signOut();
    await phone.engine.run();
    expect(phone.engine.signedOut, isTrue);
  });
}
