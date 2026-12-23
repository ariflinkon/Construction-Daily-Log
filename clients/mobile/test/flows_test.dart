import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog/src/base.dart';
import 'package:sitelog/src/capture.dart';
import 'package:sitelog/src/log.dart';
import 'package:sitelog/src/more.dart';
import 'package:sitelog/src/report.dart';

import 'harness.dart';

void main() {
  void check(
    String name,
    Future<void> Function(App app) body, {
    void Function(FakeServer server, Store? store)? prepare,
    Size size = const Size(400, 1600),
    bool signedIn = true,
  }) => testWidgets(
    name,
    (tester) => onSampleDay(() async {
      final app = await App.open(tester, locale: 'en', size: size, prepare: prepare, signedIn: signedIn);
      await body(app);
      await app.close();
    }),
  );

  Future<void> show(App app, Widget page) async {
    Navigator.of(app.tester.element(find.byType(Scaffold).last))
        .push<void>(MaterialPageRoute(builder: (_) => page))
        .ignore();
    await app.settle();
  }

  Json access(FakeServer server) => (server.sample['me'] as Json)['access'] as Json;
  Json user(FakeServer server) => (server.sample['me'] as Json)['user'] as Json;
  Finder shown(App app, String key, [Map<String, Object> values = const {}]) => find.textContaining(app.t(key, values));

  /// What the server does not know yet, and what it is given.
  void offline(FakeServer server, Store? _) => server.off = true;

  group('capture', () {
    check('records without a network, with the reason before the question, and keeps it all', (app) async {
      await app.tap(app.t('today.new_log'));
      // Another project, which has no log today.
      await app.tap(find.text('Green House Building (P01)'));
      await app.tap(find.text('Mirpur garment shed (MGS)').last);
      app.phone.mic.wasAsked = false;
      await app.tap(find.byIcon(Icons.mic));
      expect(shown(app, 'app.mic_text'), findsOneWidget);
      await app.tap(app.t('consent.go_on'));
      expect(find.text(app.t('capture.recording')), findsOneWidget);
      app.phone.mic.hears();
      // A phone call comes in, and ends.
      app.phone.mic.states.add(false);
      await app.settle();
      expect(find.text(app.t('app.interrupted')), findsOneWidget);
      app.phone.mic.states.add(true);
      await app.settle();
      app.phone.mic.hears();
      await app.tap(app.t('capture.stop'));
      expect(app.store.media(app.store.captures().single['id'] as String).single.ms, 2 * 80 * 64);

      final photo = File('${app.phone.root.path}/camera.jpg')
        ..writeAsBytesSync(File('../core/test/picture.jpg').readAsBytesSync());
      app.phone.pictures = [photo];
      await app.tap(app.t('capture.camera'));
      await app.tester.enterText(find.byType(TextField).last, 'Rods arrive tomorrow');
      await app.tap(app.t('capture.finish'));

      expect(app.store.captures(), isEmpty);
      final log = app.store.lines().firstWhere((one) => one.project.code == 'MGS');
      expect(app.store.log(log.id)!.captureNotes, 'Rods arrive tomorrow');
      expect([for (final one in app.store.changes(log.id)) one.kind], ['create', 'upload', 'upload', 'process']);
      expect(shown(app, 'app.sent_later'), findsOneWidget);
      // The app goes to the background: the system is asked to go on with it.
      app.tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      expect(app.phone.laters, 1);
      app.tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    }, prepare: offline);

    check('says what to do when the microphone is not allowed', (app) async {
      await app.tap(app.t('today.new_log'));
      app.phone.mic
        ..wasAsked = false
        ..allows = false;
      await app.tap(find.byIcon(Icons.mic));
      await app.tap(app.t('consent.go_on'));
      expect(shown(app, 'app.mic_denied'), findsOneWidget);
      expect(find.text(app.t('app.open_settings')), findsOneWidget);
    });

    check('going back while it records keeps the recording for later', (app) async {
      await app.tap(app.t('today.new_log'));
      await app.tap(find.byIcon(Icons.mic));
      app.phone.mic.hears();
      await app.tap(find.byType(BackButton));
      expect(app.site.recorder.busy, isFalse);
      expect(shown(app, 'outbox.open', {'voices': 1, 'photos': 0}), findsOneWidget);
    });

    check(
      'asks before the AI reads anything, and sends nothing when the answer is no',
      (app) async {
        await app.tap(app.t('today.new_log'));
        await app.tester.enterText(find.byType(TextField).last, 'x');
        await app.settle();
        await app.tap(find.byType(FilledButton).last);
        expect(find.text(app.t('consent.title')), findsOneWidget);
        await app.tap(app.t('common.cancel'));
        expect(app.store.changes(), isEmpty);
        expect(app.store.captures(), hasLength(1));
      },
      prepare: (server, store) {
        user(server)['ai_consent'] = false;
        store!.setFact('me', jsonEncode(server.sample['me']));
      },
    );
  });

  group('the AI', () {
    const page = CaptureScreen();
    Future<void> note(App app, String text) async {
      if (find.text('Green House Building (P01)').evaluate().isNotEmpty) {
        await app.tap(find.text('Green House Building (P01)'));
        await app.tap(find.text('Mirpur garment shed (MGS)').last);
      }
      if (text.isNotEmpty) {
        await app.tester.enterText(find.byType(TextField).last, text);
        await app.settle();
      }
    }

    List<String> sent(App app) {
      final log = app.store.lines().firstWhere((one) => one.project.code == 'MGS');
      return [for (final one in app.store.changes(log.id)) one.kind];
    }

    check(
      'reads only the note with a free key, after saying who may read it',
      (app) async {
        await show(app, page);
        expect(find.byIcon(Icons.mic), findsNothing);
        await note(app, '');
        expect(find.text(app.t('capture.empty_note')), findsOneWidget);
        await note(app, 'Rods arrive tomorrow');
        await app.tap(app.t('capture.finish_note'));
        expect(find.text(app.t('consent.free')), findsOneWidget);
        expect(find.text(app.t('consent.what')), findsNothing);
        await app.tap(app.t('consent.agree'));
        await app.tap(app.t('consent.go_on'));
        expect(sent(app), ['create', 'process']);
        // The server is told which of the two texts was read.
        expect(app.store.jsonFact('settings_waiting'), {'ai_consent': true, 'ai_consent_free': true});
      },
      prepare: (server, store) {
        allow(server, store!, 'text', free: true);
        server.off = true;
      },
    );

    check(
      'is not offered for photos alone when it only reads notes',
      (app) async {
        await show(app, page);
        await note(app, '');
        app.phone.pictures = [
          File('${app.phone.root.path}/camera.jpg')
            ..writeAsBytesSync(File('../core/test/picture.jpg').readAsBytesSync()),
        ];
        await app.tap(app.t('capture.camera'));
        expect(find.text(app.t('capture.finish_note')), findsNothing);
        await app.tap(app.t('capture.by_hand'));
        expect(sent(app), ['create', 'write', 'upload']);
      },
      prepare: (server, store) {
        allow(server, store!, 'text');
        server.off = true;
      },
    );

    check(
      'is not mentioned where it is off, and the note becomes the summary',
      (app) async {
        final word = find.textContaining(RegExp(r'\bAI\b'));
        await show(app, page);
        await note(app, 'Rods arrive tomorrow');
        expect(find.byIcon(Icons.mic), findsNothing);
        expect(word, findsNothing);
        await app.tap(app.t('capture.by_hand'));
        expect(sent(app), ['create', 'write']);
        final log = app.store.lines().firstWhere((one) => one.project.code == 'MGS');
        expect(app.store.log(log.id)!.status, 'review');
        expect(app.store.log(log.id)!.json['summary_${app.store.log(log.id)!.language}'], 'Rods arrive tomorrow');
        expect(word, findsNothing);
        await show(app, const SettingsScreen());
        expect(word, findsNothing);
      },
      prepare: (server, store) {
        allow(server, store!, 'none');
        server.off = true;
      },
    );
  });

  group('the log', () {
    check('a decision is sent once, with the version that was seen', (app) async {
      final log = app.store.log(app.sample['waiting'] as String)!;
      Json? sent;
      app.server.answers['POST /logs/${log.id}/approve'] = (request) {
        sent = jsonDecode(request.body) as Json;
        return {...log.json, 'status': 'approved', 'lock_version': log.lockVersion + 1};
      };
      await show(app, LogScreen(log.id));
      await app.tap(app.t('log.approve'));
      if (sent == null) {
        await app.tap(find.byType(FilledButton).last);
      }
      expect(sent!['lock_version'], log.lockVersion);
      expect(app.store.log(log.id)!.status, 'approved');
      expect(app.server.asked.where((one) => one.endsWith('/approve')), hasLength(1));
    });

    check('one tap puts the summary into WhatsApp, or into any app without it', (app) async {
      await show(app, LogScreen(app.approved));
      await app.tap('WhatsApp');
      expect(app.phone.opened.single.scheme, 'whatsapp');
      expect(app.phone.opened.single.queryParameters['text'], (app.sample['whatsapp'] as Json)['text']);
      expect(app.phone.shared, isEmpty);
      app.phone.opens = false;
      await app.tap('WhatsApp');
      expect(app.phone.shared.single, (app.sample['whatsapp'] as Json)['text']);
    });

    check('the PDF is shared and saved, and is there without a network the next time', (app) async {
      final name = (app.sample['report'] as Json)['file_name'];
      await show(app, ReportScreen(app.approved));
      await app.tap(app.t('report.send'));
      await app.tap(app.t('app.save_file'));
      expect((app.phone.shared.single, app.phone.saved.single), (name, name));
      app.server.off = true;
      await app.tap(find.byType(BackButton));
      await show(app, ReportScreen(app.approved));
      expect(find.text('$name'), findsOneWidget);
    });

    check('typed words are not lost by a wrong touch', (app) async {
      await show(app, LogScreen(app.review));
      await app.tap(find.text(app.t('common.edit')));
      await app.tester.enterText(find.byType(TextFormField).first, 'Other words');
      await app.settle();
      await app.tap(find.byType(BackButton));
      expect(find.text(app.t('app.discard')), findsOneWidget);
      await app.tap(app.t('common.keep'));
      expect(find.text('Other words'), findsOneWidget);
    });
  });

  group('the plan and the version', () {
    for (final state in ['suspended', 'read_only']) {
      check(
        '$state: everything can be read, nothing new is written',
        (app) async {
          expect(shown(app, 'access.$state'), findsOneWidget);
          expect(find.text(app.t('today.new_log')), findsNothing);
          expect(find.text(app.t('today.no_work')), findsNothing);
          await show(app, LogScreen(app.review));
          expect(find.text(app.t('common.edit')), findsNothing);
          expect(find.text(app.t('log.approve')), findsNothing);
          await show(app, ReportScreen(app.approved));
          expect(find.text(app.t('report.send')), findsOneWidget);
        },
        prepare: (server, store) {
          access(server)['state'] = state;
          store!.setFact('me', jsonEncode(server.sample['me']));
        },
      );
    }

    check(
      'says how much is used before it is all used',
      (app) async {
        expect(
          shown(app, 'app.usage_warn', {
            'what': 'AI logs',
            'used': 270,
            'limit': 300,
            'date': app.t.date(access(app.server)['resets_at'] as String),
          }),
          findsOneWidget,
        );
      },
      prepare: (server, store) {
        (access(server)['usage'] as Json)['ai_logs'] = {'used': 270, 'limit': 300, 'warn': true, 'full': false};
        store!.setFact('me', jsonEncode(server.sample['me']));
      },
    );

    check(
      'below the oldest allowed version nothing new starts, but what waits is still sent',
      (app) async {
        expect(shown(app, 'app.update_required'), findsOneWidget);
        expect(find.text(app.t('today.new_log')), findsNothing);
        expect(app.server.asked, contains('POST /logs'));
        await app.tap(app.t('app.update'));
        // It came from the store, so the store updates it.
        expect(app.phone.opened.single.scheme, 'market');
      },
      prepare: (server, store) {
        server.answers['GET /app/release'] = (_) => {
          'newest': {
            'version': '2.0.0',
            'build': 9,
            'url': 'https://geckox.net/x.apk',
            'notes_bn': null,
            'notes_en': null,
            'sha256': null,
          },
          'update': 'required',
        };
        final project = store!.projects().last;
        store.add(
          'a',
          'create',
          id: 'a',
          body: {'project_id': project.id, 'date': '2026-12-01', 'manual': true},
          base: {'project': project.json},
        );
      },
    );

    check(
      'a file from geckox.net is updated from there',
      (app) async {
        app.phone.app.fromStore = false;
        await app.tap(app.t('app.update'));
        expect(app.phone.opened.single, Uri.parse('https://geckox.net/x.apk'));
        expect(find.text(app.t('today.new_log')), findsOneWidget);
      },
      prepare: (server, _) => server.answers['GET /app/release'] = (_) => {
        'newest': {
          'version': '2.0.0',
          'build': 9,
          'url': 'https://geckox.net/x.apk',
          'notes_bn': null,
          'notes_en': null,
          'sha256': null,
        },
        'update': 'available',
      },
    );
  });

  group('signing out and deleting', () {
    check('frees the place and leaves nothing on the phone', (app) async {
      final folder = app.store.folder;
      await show(app, const SettingsScreen());
      await app.tap(app.t('nav.logout'));
      expect(shown(app, 'app.sign_out_text'), findsOneWidget);
      await app.tap(find.widgetWithText(FilledButton, app.t('nav.logout')));
      expect(find.text(app.t('app.sign_in')), findsOneWidget);
      expect(app.server.asked, contains('POST /auth/logout'));
      expect(folder.existsSync(), isFalse);
      expect(app.phone.vault.values, isEmpty);
      expect(app.phone.key.forgotten, isTrue);
    });

    check('warns about what was not sent, and that the place stays taken without a network', (app) async {
      final log = app.store.log(app.review)!;
      app.site.work.patch(log, {'weather_note': 'x'});
      await show(app, const SettingsScreen());
      await app.tap(app.t('nav.logout'));
      expect(shown(app, 'app.sign_out_unsent', {'n': 1, 'voices': 0, 'photos': 0}), findsOneWidget);
      await app.tap(app.t('app.sign_out_lose'));
      expect(shown(app, 'app.sign_out_offline_text'), findsOneWidget);
      await app.tap(app.t('common.cancel'));
      expect(app.store.changes(), hasLength(1));
      await app.tap(app.t('nav.logout'));
      await app.tap(app.t('app.sign_out_lose'));
      await app.tap(app.t('app.sign_out_anyway'));
      expect(find.text(app.t('app.sign_in')), findsOneWidget);
    }, prepare: offline);

    check('the account can be deleted in the app, and kept again', (app) async {
      final me = user(app.server);
      app.server.answers['POST /me/deletion'] = (_) => me..['delete_requested_at'] = '2026-12-22T04:00:00Z';
      app.server.answers['DELETE /me/deletion'] = (_) => me..['delete_requested_at'] = null;
      await show(app, const SettingsScreen());
      await app.tap(find.widgetWithText(TextButton, app.t('account.delete')));
      expect(app.server.asked, isNot(contains('POST /me/deletion')));
      await app.tap(app.t('account.yes'));
      expect(shown(app, 'account.on', {'date': '21 January 2027'}), findsOneWidget);
      await app.tap(app.t('account.keep'));
      expect(find.widgetWithText(TextButton, app.t('account.delete')), findsOneWidget);
    });

    check('somebody who stops in the browser is where they were', (app) async {
      await app.tap(app.t('app.sign_in'));
      expect(find.text(app.t('app.sign_in')), findsOneWidget);
      expect(find.byType(SnackBar), findsNothing);
    }, signedIn: false);
  });

  check('a tablet gets the places at the side', (app) async {
    expect(find.byType(NavigationRail), findsOneWidget);
    expect(find.byType(NavigationBar), findsNothing);
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/tablet.png'));
  }, size: const Size(1000, 700));

  test('every text exists in both languages', () {
    final keys = <String>{
      for (final file in Directory('lib').listSync(recursive: true).whereType<File>())
        for (final found in RegExp(
          r"\bt\(\s*(?:[^'()]*\? )?'([a-z_]+\.[a-z_]+)'(?:\s*:\s*'([a-z_]+\.[a-z_]+)')?",
        ).allMatches(file.readAsStringSync())) ...[found[1]!, ?found[2]],
    };
    expect(keys.length, greaterThan(150));
    for (final locale in ['bn', 'en']) {
      final t = Texts(locale, locale);
      for (final key in keys) {
        expect(() => t(key), returnsNormally, reason: key);
      }
    }
  });

  test('the stores: no price and no way to buy in the app', () {
    // Amounts that the company wrote itself are shown with ৳. A price would be a number in the app.
    final words = RegExp(
      r'৳\s*[\d০-৯]|BDT|\btaka\b(?!\()|টাকা|/pricing|/plans|/checkout|\bbuy\b|\bupgrade\b|কিনুন|see_plan',
      caseSensitive: false,
    );
    for (final file in [
      ...Directory('lib').listSync(recursive: true).whereType<File>(),
      File('../lang/bn.ts'),
      File('../lang/en.ts'),
    ]) {
      // The money of the company itself has a place in the menu, called just that.
      final text = file.readAsStringSync().replaceFirst("'app.menu_money': 'টাকা'", '');
      expect(words.allMatches(text).map((one) => one[0]), isEmpty, reason: file.path);
    }
  });
}
