import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog_core/sitelog_core.dart';

void main() {
  late Directory folder;
  late Store store;
  setUp(() => store = Store.open(folder = Directory.systemTemp.createTempSync('store')));
  tearDown(() {
    if (folder.existsSync()) {
      store.erase();
    }
  });

  Json create(String day) => {'project_id': 'p', 'date': day, 'language': 'bn'};
  const project = {
    'project': {'id': 'p', 'code': 'P01', 'name_bn': 'ভবন', 'name_en': null},
  };

  test('what was made here is there after the app was ended', () {
    store.add('a', 'create', id: 'a', body: create('2026-12-22'), base: project);
    store.add(
      'a',
      'item_add',
      target: 'r',
      body: {
        'section': 'work_done',
        'data': {'activity': 'ঢালাই'},
      },
    );
    store.close();
    store = Store.open(folder);
    expect(store.log('a')!.items.workDone.single.data.activity, 'ঢালাই');
    expect(store.lines(day: '2026-12-22').single.waiting, 2);
    expect(store.lines(project: 'other'), isEmpty);
    expect(store.lines(statuses: {'approved'}), isEmpty);
  });

  test('all of it is kept, or nothing', () {
    expect(
      () => store.together(() {
        store.setFact('one', '1');
        throw StateError('half way');
      }),
      throwsStateError,
    );
    expect(store.fact('one'), isNull);
  });

  test('one sender at a time, and a dead one does not block for ever', () async {
    final other = Store.open(folder);
    expect(store.take('send', 'app', const Duration(milliseconds: 60)), isTrue);
    expect(other.take('send', 'worker', const Duration(seconds: 1)), isFalse);
    expect(store.take('send', 'app', const Duration(milliseconds: 60)), isTrue);
    await Future<void>.delayed(const Duration(milliseconds: 90));
    expect(other.take('send', 'worker', const Duration(seconds: 1)), isTrue);
    store.give('send', 'app');
    expect(store.take('send', 'app', const Duration(seconds: 1)), isFalse);
    other.close();
  });

  test('the app notices what the background worker wrote', () {
    final other = Store.open(folder);
    var told = 0;
    store
      ..look()
      ..addListener(() => told++)
      ..look();
    expect(told, 0);
    other.setFact('cursor', 'x');
    store.look();
    expect(told, 1);
    other.close();
  });

  test('a new copy from the server keeps what was not sent', () {
    store.add('a', 'create', id: 'a', body: create('2026-12-22'), base: project);
    store.startAgain();
    expect(store.log('a'), isNotNull);
  });

  test('signing out leaves nothing behind', () {
    store.setFact('me', '{}');
    store.erase();
    expect(folder.existsSync(), isFalse);
  });

  test('only the same field changed to something else is a clash', () {
    const base = {'a': 1, 'b': 'x'};
    expect(clashes(base, {'a': 2}, {'a': 1, 'b': 'y'}), isEmpty);
    expect(clashes(base, {'a': 2}, {'a': 2, 'b': 'x'}), isEmpty);
    expect(clashes(base, {'a': 2, 'b': 'z'}, {'a': 3, 'b': 'x'}), ['a']);
  });
}
