import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_core/sitelog_core.dart';

import 'backend.dart';

/// Real answers of the server for the tests of the screens, which have no server.
/// SITELOG_SAMPLE=write makes the file anew. Otherwise this checks that the server still answers in that shape.
void main() {
  setUpAll(startBackend);
  final file = File('../mobile/test/sample.json'), works = File('../mobile/test/works.json');

  test('the sample of the screens is what the server says', () async {
    final phone = await Phone.signIn(person(access: {'plan': 'business', 'plan_name': 'Business'}));
    final work = phone.work, client = phone.client;
    String day(int ago) => dayOf(DateTime.now().subtract(Duration(days: ago)));
    Future<void> sent() => phone.until(() => phone.store.changes().isEmpty);
    await client.updateProject(phone.project.id, {
      'name_en': 'Green House Building',
      'location': 'বনানী, ঢাকা',
      'lock_version': phone.project.lockVersion,
    });
    await client.createProject({
      'name_bn': 'মিরপুর গার্মেন্টস শেড',
      'name_en': 'Mirpur garment shed',
      'code': 'MGS',
    }, key: newId());
    await phone.until(
      () => phone.store.projects().length == 2 && phone.store.projects().every((one) => one.nameEn != null),
    );
    final [first, second] = phone.store.projects()..sort((a, b) => b.code == 'MGS' ? -1 : 1);
    work.settings({'ai_consent': true});

    Future<String> captured(Project project, int ago) async {
      final id = work.finish(
        phone.capture(photos: 2),
        project: project,
        date: day(ago),
        language: 'bn',
        note: 'আজ কলাম ঢালাই হয়েছে।',
      );
      await phone.until(() => phone.store.changes().isEmpty && phone.log(id).status == 'review');
      return id;
    }

    Future<void> checked(String id) async {
      for (final row in [for (final rows in phone.log(id).items.json.values) ...(rows as List)]) {
        work.checkRow(phone.log(id), row as Json);
      }
      await sent();
    }

    final approved = await captured(first, 1);
    await checked(approved);
    work.approve(phone.log(approved));
    await sent();
    final waiting = await captured(first, 2);
    await checked(waiting);
    work.submit(phone.log(waiting));
    work.createByHand(first, date: day(4), language: 'bn', noWork: 'weather', hoursLost: 8);
    final review = await captured(first, 0);
    await sent();
    var report = await client.createReport(approved, {'language': 'bn', 'revision': 1}, key: newId());
    for (var n = 0; n < 40 && report.status != 'ready'; n++) {
      await Future<void>.delayed(const Duration(milliseconds: 500));
      report = await client.report(report.id);
    }
    expect(report.status, 'ready');
    expect(second.code, 'MGS');

    // Money, people, store and papers: one record of every kind, and what the pages of them ask.
    final made = await fillWorks(phone, first);
    await client.addRecordFile(made['drawing'] as String, Attachment('S-101.jpg', picture), key: newId());
    final locales = <String, Json>{};
    for (final locale in ['bn', 'en']) {
      await client.updateMe({'locale': locale, 'digits': locale});
      phone.air.heard = {};
      await _askAll(Works(client, phone.store, phone.engine, () => locale), first.id, made, day(0));
      locales[locale] = phone.air.heard!;
      phone.air.heard = null;
    }
    await client.updateMe({'locale': 'bn', 'digits': 'bn'});

    final sample = {
      'at': DateTime.now().toUtc().toIso8601String(),
      'review': review,
      'approved': approved,
      'waiting': waiting,
      'me': (await client.me()).json,
      'config': (await client.appConfig()).json,
      'changes': (await client.sync()).json,
      'notifications': (await client.notifications()).json,
      'ledger': (await client.materialsLedger(first.id)).json,
      'report': report.json,
      'whatsapp': (await client.whatsappSummary(approved, lang: 'bn')).json,
    };
    if (Platform.environment['SITELOG_SAMPLE'] == 'write') {
      file.writeAsStringSync('${const JsonEncoder.withIndent(' ').convert(sample)}\n');
      works.writeAsStringSync('${jsonEncode({'made': made, ...locales})}\n');
    }
    final kept = jsonDecode(file.readAsStringSync()) as Json;
    expect(kept.keys, sample.keys);
    for (final name in ['me', 'config', 'notifications', 'ledger', 'report', 'whatsapp']) {
      expect((kept[name] as Json).keys.toSet(), (sample[name]! as Json).keys.toSet(), reason: name);
    }
    final keptWorks = jsonDecode(works.readAsStringSync()) as Json;
    expect((keptWorks['made'] as Json).keys.toSet(), made.keys.toSet());
    expect((keptWorks['bn'] as Json).length, locales['bn']!.length);
    Set<String> fields(Json sample) => {
      for (final one in (sample['changes'] as Json)['changes'] as List)
        for (final key in ((one as Json)['data'] as Json?)?.keys ?? const <String>[]) '${one['entity']}.$key',
    };
    expect(fields(kept), fields(sample.cast()));
  }, timeout: const Timeout(Duration(minutes: 5)));
}

/// Everything that the pages of the app ask, in the language of the person.
Future<void> _askAll(Works works, String project, Json made, String today) async {
  // More in one minute than a person ever asks.
  Future<T> ask<T>(Ask<T> what) async {
    try {
      return await works.fresh(what);
    } on ApiError catch (error) {
      if (error.code != 'RATE_LIMITED') {
        rethrow;
      }
      await Future<void>.delayed(error.retryAfter ?? const Duration(seconds: 10));
      return ask(what);
    }
  }

  final kinds = {for (final one in (await ask(works.kinds())).kinds) one.name: one};
  await ask(works.figures());
  await ask(works.templates());
  await ask(works.people());
  for (final name in ['overview', 'todo']) {
    await ask(works.figure(name));
  }
  for (final name in ['project', 'profit', 's_curve', 'phase_grid', 'compare', 'stock', 'handover', 'lookahead']) {
    await ask(works.figure(name, project: project));
  }
  for (final kind in ['expense', 'bill', 'worker', 'letter', 'drawing']) {
    await ask(works.records(Filter(kind)));
    await ask(works.records(Filter(kind, project: project)));
  }
  await ask(works.records(Filter('checkin', from: today, to: today)));
  await ask(works.records(Filter('attendance', project: project, from: today, to: today)));
  for (final kind in ['attendance', 'expense', 'grn', 'letter']) {
    await ask(works.prefill(kind, project: project));
  }
  for (final name in ['bill', 'grn', 'attendance', 'expense', 'drawing', 'snag', 'order', 'activity', 'letter']) {
    final record = await ask(works.record(made[name] as String));
    await ask(works.history(record.id, record.lockVersion));
  }
  for (final kind in ['activity', 'milestone', 'task']) {
    await ask(works.every(kind, project));
  }
  await ask(works.every('snag', project, ref: made['drawing'] as String));
  await ask(works.photos(project));
  // Every list to choose from, as the forms and the reports ask for them.
  final lists = {
    for (final kind in kinds.values)
      for (final field in [...kind.fields, for (final part in kind.lines) ...part.fields])
        if (field.kinds?.isNotEmpty ?? false) field.kinds!.join(','),
  };
  for (final list in lists) {
    await ask(works.choices(list.split(','), project));
  }
}
