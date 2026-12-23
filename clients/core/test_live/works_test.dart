import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_core/sitelog_core.dart';

import 'backend.dart';

/// Money, people, store and papers against the real backend.
void main() {
  setUpAll(startBackend);
  final business = <String, Object?>{'plan': 'business', 'plan_name': 'Business'};
  Works works(Phone phone) => Works(phone.client, phone.store, phone.engine, () => 'en');

  /// Something that was paid out of the cash of this company.
  Future<Json Function({num amount})> spent(Phone phone) async {
    final cash = await phone.client.createRecord({
      'kind': 'account',
      'project_id': null,
      'data': {'name': 'Cash', 'type': 'cash'},
    }, key: newId());
    return ({num amount = 120}) => {
      'kind': 'expense',
      'project_id': phone.project.id,
      'data': {
        'date': dayOf(DateTime.now()),
        'category': 'transport',
        'amount': amount,
        'about': 'Sand',
        'pay': 'paid',
        'account': cash.id,
      },
    };
  }

  test('every kind of record can be read, with its history and its book', () async {
    final phone = await Phone.signIn(person(access: business));
    final made = await fillWorks(phone, phone.project), it = works(phone);
    final kinds = {for (final one in (await it.fresh(it.kinds())).kinds) one.name: one};
    made.addAll({'party': made['client'], 'account': made['bank']});
    expect(
      made.keys.toSet().containsAll(kinds.keys),
      isTrue,
      reason: '${kinds.keys.toSet().difference(made.keys.toSet())}',
    );
    for (final name in kinds.keys) {
      final record = await it.fresh(it.record(made[name] as String));
      expect(record.kind, name);
      for (final field in kinds[name]!.fields) {
        // Every type of value has words, whatever the server sends.
        expect(
          show(Texts('en', 'en'), field.type, record.data[field.name], field: field, refs: record.refs),
          isA<String>(),
        );
      }
      expect(record.number, isNotEmpty);
    }
    // A minute has room for 300 questions, so the books are asked for the kinds with a page of their own.
    for (final name in ['expense', 'worker', 'grn', 'bill', 'snag', 'drawing']) {
      expect((await it.fresh(it.records(Filter(name)))).items.map((one) => one.id), contains(made[name]));
    }
  }, timeout: const Timeout(Duration(minutes: 3)));

  test('written without a network, sent once with its photo, although answers get lost', () async {
    final phone = await Phone.signIn(), it = works(phone), expense = await spent(phone);
    phone.air.off = true;
    final id = newId();
    expect(await it.create(id, expense(), title: 'Expense: Sand', files: [Attachment('receipt.jpg', picture)]), isNull);
    expect(phone.store.papers().single.title, 'Expense: Sand');
    // The app is ended in the meantime.
    phone
      ..restart()
      ..air.off = false
      ..air.loses = 0.3;
    await phone.until(() => phone.store.papers().isEmpty, seconds: 40);
    phone.air.loses = 0;
    final all = await works(phone).fresh(works(phone).records(const Filter('expense')));
    expect(all.items, hasLength(1));
    final record = await phone.client.record(all.items.single.id);
    expect(record.data['amount'], 120);
    expect(record.files.single.name, 'receipt.jpg');
    expect(await phone.client.recordFile(record.files.single.id), isNotEmpty);
  }, timeout: const Timeout(Duration(minutes: 2)));

  test('what the server refuses is said at the field, and later the entry waits for the person', () async {
    final phone = await Phone.signIn(), it = works(phone), expense = await spent(phone);
    await expectLater(
      it.create(newId(), expense(amount: -5), title: 'x'),
      throwsA(
        isA<ApiError>().having((error) => (error.details['fields'] as Json).keys, 'fields', contains('data.amount')),
      ),
    );
    expect(phone.store.papers(), isEmpty);
    phone.air.off = true;
    await it.create(newId(), expense(amount: -5), title: 'x');
    phone.air.off = false;
    await phone.until(() => phone.store.papers().single.error != null);
    expect(phone.store.papers().single.error!.code, isNotEmpty);
  });

  test('two people change the same record: the second is told, and nothing is lost', () async {
    final phone = await Phone.signIn(), it = works(phone);
    Json named(String name) => {'name': name, 'type': 'supplier'};
    final record = (await it.create(newId(), {
      'kind': 'party',
      'project_id': null,
      'data': named('Rahman'),
    }, title: 'x'))!;
    Json change(String name) => {'data': named(name), 'lock_version': record.lockVersion};
    final changed = await it.put((client) => client.updateRecord(record.id, change('Rahman Traders')));
    expect(changed.data['name'], 'Rahman Traders');
    expect(it.kept(it.record(record.id))!.$1.data['name'], 'Rahman Traders');
    await expectLater(
      phone.client.updateRecord(record.id, change('Karim')),
      throwsA(isA<ApiError>().having((error) => error.code, 'code', 'CONFLICT')),
    );
  });

  test('somebody comes to the site and leaves, with or without a place', () async {
    final phone = await Phone.signIn(person(access: business)), it = works(phone);
    final came = await it.put(
      (client) => client.createRecord({
        'kind': 'checkin',
        'project_id': phone.project.id,
        'data': {'latitude': 23.79, 'longitude': 90.41, 'accuracy': 9},
      }, key: newId()),
    );
    expect(came.data['person'], (await phone.client.me()).user.id);
    expect(came.data['out_at'], isNull);
    final left = await it.put(
      (client) => client.updateRecord(came.id, {'data': <String, Object?>{}, 'lock_version': came.lockVersion}),
    );
    expect(left.data['out_at'], isNotNull);
  });

  test('marks on a photo are a copy, and the photo stays as it was', () async {
    final phone = await Phone.signIn();
    final log = phone.work.finish(
      phone.capture(voices: 0),
      project: phone.project,
      date: dayOf(DateTime.now()),
      language: 'bn',
      note: 'x',
      process: false,
      write: true,
    );
    await phone.until(() => phone.store.changes().isEmpty && phone.log(log).photos.isNotEmpty);
    final photo = phone.log(log).photos.single;
    final marked = await phone.client.markPhoto(
      photo.id,
      Attachment('marks.jpg', picture),
      shapes: '[{"tool":"arrow","color":"#e02020","points":[[0.1,0.1],[0.5,0.5]]}]',
    );
    expect(marked.marked, isTrue);
    expect(await phone.client.markedPhoto(photo.id), isNotEmpty);
    expect((await phone.client.unmarkPhoto(photo.id)).marked, isFalse);
  });

  test('a part that the plan does not have is refused by the server too', () async {
    final phone = await Phone.signIn();
    await expectLater(
      phone.client.createRecord({
        'kind': 'budget',
        'project_id': phone.project.id,
        'data': {'category': 'material', 'amount': 1},
      }, key: newId()),
      throwsA(isA<ApiError>()),
    );
  });
}
