import 'dart:convert';
import 'dart:ui' show SemanticsAction;

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:sitelog/src/base.dart';
import 'package:sitelog/src/log.dart';
import 'package:sitelog/src/projects.dart' show ProjectForm;
import 'package:sitelog/src/works/attendance.dart';
import 'package:sitelog/src/works/drawing.dart';
import 'package:sitelog/src/works/marks.dart';
import 'package:sitelog/src/works/menu.dart';
import 'package:sitelog/src/form.dart' show Labelled;
import 'package:sitelog/src/works/pieces.dart' show NotInPlan;
import 'package:sitelog/src/works/record.dart';
import 'package:sitelog/src/works/record_form.dart';
import 'package:sitelog/src/works/timeline.dart';

import 'harness.dart';

/// Money, people, store, plans and papers: what a person does, and what the server is told.
void main() {
  void check(
    String name,
    Future<void> Function(App app) body, {
    void Function(FakeServer server, Store? store)? prepare,
    Size size = const Size(400, 2400),
  }) => testWidgets(
    name,
    (tester) => onSampleDay(() async {
      final app = await App.open(tester, locale: 'en', size: size, prepare: prepare);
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

  String site(App app) => app.store.projects().firstWhere((one) => one.code != 'MGS').id;
  Json read(http.Request request) => jsonDecode(request.body) as Json;
  Json about(String kind) => {...(works['en'] as Json)['/records/${made(kind)}'] as Json};
  Finder named(String label) => find.descendant(
    of: find.byWidgetPredicate((one) => one is Labelled && one.label.startsWith(label)),
    matching: find.byType(TextField),
  );

  /// Changes what the plan or the role of this person allows.
  void Function(FakeServer, Store?) me(void Function(Json me) change) => (server, store) {
    final me = server.sample['me'] as Json;
    change(me);
    store!.setFact('me', jsonEncode(me));
  };
  Map<String, dynamic> parts(Json me) => (me['access'] as Json)['parts'] as Json;
  Map<String, dynamic> rights(Json me) => (me['company'] as Json)['rights'] as Json;

  List<String> bar(App app) => [
    for (final one in app.tester.widgetList<NavigationDestination>(find.byType(NavigationDestination))) one.label,
  ];

  group('the menu', () {
    check('the most used places are always at the bottom, and all of them on the first page', (app) async {
      expect(bar(app), ['Today', 'Dashboard', 'Money', 'Attendance', 'All menus']);
      expect(find.text('Main menu'), findsOneWidget);
      for (final name in [
        'Projects',
        'Store',
        'Subs',
        'Contract & bills',
        'Schedule',
        'Quality',
        'Drawings',
        'Client',
        'Reports',
        'History',
      ]) {
        expect(find.text(name), findsOneWidget, reason: name);
      }
      await app.tap('Store');
      expect(find.byType(AreaScreen), findsOneWidget);
      expect(find.text('Concrete and bar calculator'), findsOneWidget);
    }, size: const Size(400, 1400));

    check(
      'somebody who may not see money gets other places, and no tile that leads to nothing',
      (app) async {
        expect(bar(app), ['Today', 'Store', 'Schedule', 'All menus']);
        expect(find.text('Client'), findsNothing);
      },
      prepare: me((me) {
        rights(me).updateAll((name, _) => const {'read', 'store.see', 'logs.write', 'site.write'}.contains(name));
        parts(me)['dashboard'] = false;
      }),
    );

    check('the search finds every page by its name', (app) async {
      await app.tap('All menus');
      await app.tester.enterText(find.byType(TextField), 'chequ');
      await app.settle();
      expect(find.byType(ListTile), findsOneWidget);
      await app.tester.enterText(find.byType(TextField), 'profit');
      await app.settle();
      await app.tap('Profit and loss');
      expect(find.text('Income by category'), findsNothing);
      expect(app.server.asked, contains('GET /figures/profit'));
    });

    check('what the plan does not have is shown closed, with no price and no way to buy', (app) async {
      await app.tap('Money');
      expect(find.byIcon(Icons.lock_outline), findsWidgets);
      await app.tap('Budgets');
      expect(find.byType(NotInPlan), findsOneWidget);
      expect(find.textContaining(RegExp('৳|buy|upgrade|pric', caseSensitive: false)), findsNothing);
    }, prepare: me((me) => parts(me)['budget'] = false));
  });

  group('an entry', () {
    check('says what is missing, and is sent with numbers and not words', (app) async {
      Json? sent;
      app.server.answers['POST /records'] = (request) {
        sent = read(request);
        return about('expense');
      };
      await show(app, RecordFormScreen('expense', project: site(app)));
      await app.tap('Save');
      expect(find.text(app.t('works.look_above')), findsOneWidget);
      expect(sent, isNull);
      await app.tester.enterText(named('Amount'), '২,৫০০.৫');
      await app.tester.enterText(named('What it was for'), 'Sand');
      await app.tap(
        find.descendant(
          of: find.byWidgetPredicate((one) => one is Labelled && one.label.startsWith('Category')),
          matching: find.byIcon(Icons.arrow_drop_down),
        ),
      );
      await app.tap(find.text('Transport').last);
      await app.tap('Save');
      expect(sent!['kind'], 'expense');
      expect(sent!['project_id'], site(app));
      expect(sent!['data'], containsPair('amount', 2500.5));
      expect(sent!['data'], containsPair('category', 'transport'));
      expect(app.store.papers(), isEmpty);
      expect(find.byType(RecordFormScreen), findsNothing);
    });

    check('a choice from a list does not bring the keyboard back', (app) async {
      await show(app, RecordFormScreen('expense', project: site(app)));
      await app.tester.showKeyboard(named('Amount'));
      final keyboard = app.tester.testTextInput..hide();
      await app.tap(
        find.descendant(
          of: find.byWidgetPredicate((one) => one is Labelled && one.label.startsWith('Category')),
          matching: find.byIcon(Icons.arrow_drop_down),
        ),
      );
      await app.tap(find.text('Transport').last);
      expect(keyboard.isVisible, isFalse);
      // The same after a page to choose from.
      await app.tester.showKeyboard(named('Amount'));
      await app.tap(
        find.descendant(
          of: find.byWidgetPredicate((one) => one is Labelled && one.label.startsWith('Account')),
          matching: find.byType(InkWell),
        ),
      );
      expect(keyboard.isVisible, isFalse);
      await app.tap(find.byType(CloseButton));
      expect(keyboard.isVisible, isFalse);
      expect(
        app.tester
            .widget<EditableText>(find.descendant(of: named('Amount'), matching: find.byType(EditableText)))
            .focusNode
            .hasFocus,
        isFalse,
      );
    });

    check('what the server refuses is said at the field', (app) async {
      app.server.answers['POST /records'] = (_) => throw ApiError(
        'VALIDATION_FAILED',
        details: {
          'fields': {
            'data.amount': ['Too much for one day.'],
          },
        },
      );
      await show(
        app,
        RecordFormScreen(
          'expense',
          project: site(app),
          start: const (data: {'category': 'food', 'pay': 'paid', 'date': '2026-12-23'}, lines: {}, refs: {}),
        ),
      );
      await app.tester.enterText(named('Amount'), '9');
      await app.tap('Save');
      expect(find.text('Too much for one day.'), findsOneWidget);
      expect(app.store.papers(), isEmpty);
    });

    check('without a network it waits on the phone, and goes by itself later, once', (app) async {
      await show(
        app,
        RecordFormScreen(
          'expense',
          project: site(app),
          start: const (data: {'category': 'food', 'pay': 'paid', 'date': '2026-12-23'}, lines: {}, refs: {}),
        ),
      );
      app.server.off = true;
      await app.tester.enterText(named('Amount'), '120');
      await app.tap('Save');
      expect(app.store.papers(), hasLength(1));
      expect(find.text(app.t('app.papers_wait')), findsOneWidget);
      final keys = <String?>[];
      app.server
        ..answers['POST /records'] = (request) {
          keys.add(request.headers['Idempotency-Key']);
          return about('expense');
        }
        ..off = false;
      app.phone.changes.add(null);
      await app.settle();
      await app.settle();
      expect(keys, hasLength(1));
      expect(app.store.papers(), isEmpty);
      expect(find.text(app.t('app.papers_wait')), findsNothing);
    });

    check('one that is refused later can be corrected', (app) async {
      await show(
        app,
        RecordFormScreen(
          'expense',
          project: site(app),
          start: const (data: {'category': 'food', 'pay': 'paid', 'date': '2026-12-23'}, lines: {}, refs: {}),
        ),
      );
      app.server.off = true;
      await app.tester.enterText(named('Amount'), '120');
      await app.tap('Save');
      app.server
        ..answers['POST /records'] = ((_) => throw ApiError('FORBIDDEN'))
        ..off = false;
      app.phone.changes.add(null);
      await app.settle();
      await app.settle();
      expect(find.text('Refused: FORBIDDEN'), findsOneWidget);
      await app.tap(app.t('app.paper_fix'));
      expect(find.widgetWithText(TextField, '120'), findsOneWidget);
      app.server.answers['POST /records'] = (_) => about('expense');
      await app.tap('Save');
      expect(app.store.papers(), isEmpty);
    });

    check('typed words are not lost by a wrong touch', (app) async {
      await show(app, RecordFormScreen('expense', project: site(app)));
      await app.tester.enterText(named('Amount'), '7');
      await app.settle();
      await app.tap(find.byType(BackButton));
      expect(find.text(app.t('app.discard')), findsOneWidget);
      await app.tap(app.t('common.keep'));
      expect(find.widgetWithText(TextField, '7'), findsOneWidget);
    });

    check('a record is opened again without a network, with the time of the copy', (app) async {
      await show(app, RecordScreen(made('bill')));
      expect(find.text('Running bill'), findsOneWidget);
      expect(find.text('Net payable'), findsWidgets);
      await app.tap(find.byType(BackButton));
      app.server.off = true;
      await show(app, RecordScreen(made('bill')));
      expect(find.text('Net payable'), findsWidgets);
      expect(find.textContaining(app.t('app.old_copy', {'time': ''}).substring(0, 8)), findsWidgets);
    });

    check('a decision goes with the version that was seen', (app) async {
      Json? sent;
      app.server.answers['POST /records/${made('bill')}/move'] = (request) {
        sent = read(request);
        return about('bill')..['status'] = 'paid';
      };
      await show(app, RecordScreen(made('bill')));
      await app.tap('Mark as paid');
      if (sent == null) {
        await app.tap(find.byType(FilledButton).last);
      }
      expect(sent, {'status': 'paid', 'note': null, 'lock_version': about('bill')['lock_version']});
    });
  });

  group('on the site', () {
    check('the attendance of the day is sent as it was tapped', (app) async {
      Json? sent;
      app.server.answers['PATCH /records/${made('attendance')}'] = (request) {
        sent = read(request);
        return about('attendance');
      };
      await show(app, AttendanceScreen(project: site(app)));
      await app.tap(find.text('Absent').last);
      await app.tap('Save');
      final lines = (sent!['lines'] as Json)['workers'] as List;
      expect([for (final one in lines) (one as Json)['day']], ['full', 'absent']);
      expect(sent!['lock_version'], about('attendance')['lock_version']);
    });

    check('the place is explained before it is asked, and nobody has to give it', (app) async {
      final sent = <Json>[];
      app.server.answers['PATCH /records/${made('checkin')}'] = (request) {
        sent.add(read(request));
        return about('expense')..['id'] = made('checkin');
      };
      app.phone.spot = (latitude: 23.79, longitude: 90.41, accuracy: 9);
      await app.tap(app.t('checkin.leave'));
      expect(find.text(app.t('app.place_title')), findsOneWidget);
      expect(sent, isEmpty);
      await app.tap(app.t('app.place_without'));
      expect(sent.single['data'], isEmpty);
      await app.tap(app.t('checkin.leave'));
      await app.tap(app.t('app.place_yes'));
      expect(sent.last['data'], {'latitude': 23.79, 'longitude': 90.41, 'accuracy': 9});
      // Said once is enough.
      await app.tap(app.t('checkin.leave'));
      expect(sent, hasLength(3));
    });

    check('a screen reader finds the buttons that belong to a box', (app) async {
      await show(app, ProjectForm(project: site(app)));
      final button = app.tester.getSemantics(find.text(app.t('projects.i_am_here')));
      expect(button.label, app.t('projects.i_am_here'));
      expect(button.getSemanticsData().hasAction(SemanticsAction.tap), isTrue);
    });

    check('marks go on a copy of the photo', (app) async {
      final photo = app.store.log(app.review)!.photos.first;
      List<int>? body;
      app.server.answers['POST /photos/${photo.id}/marks'] = (request) {
        body = request.bodyBytes;
        return {...photo.json, 'marked': true};
      };
      await show(app, MarksScreen(photo));
      await app.tester.drag(
        find.byWidgetPredicate((one) => one is CustomPaint && one.foregroundPainter is Marks),
        const Offset(90, 60),
      );
      await app.settle();
      await app.tap('Save');
      // The picture is packed beside the app, which takes as long as the computer is busy.
      for (var n = 0; n < 40 && body == null; n++) {
        await app.settle();
      }
      await app.settle();
      final words = latin1.decode(body!);
      expect(words, contains('"tool":"arrow"'));
      expect(words, contains('\xff\xd8\xff'), reason: 'A JPEG goes along.');
      expect(find.byType(MarksScreen), findsNothing);
    });

    check('a touch on the drawing starts a snag at that place', (app) async {
      await show(app, DrawingScreen(made('drawing')));
      await app.tap(app.t('drawing.pin'));
      await app.tester.tapAt(app.tester.getCenter(find.byType(RawImage).first));
      await app.settle();
      Json? sent;
      app.server.answers['POST /records'] = (request) {
        sent = read(request);
        return about('snag');
      };
      expect(find.byType(RecordFormScreen), findsOneWidget);
      await app.tester.enterText(find.byType(TextField).first, 'Crack');
      await app.tap('Save');
      final data = sent!['data'] as Json;
      expect(data['drawing'], made('drawing'));
      expect(data['x'], closeTo(0.5, 0.02));
      expect(data['y'], closeTo(0.5, 0.02));
    });

    check('two photos lie on top of each other to compare', (app) async {
      await show(app, TimelineScreen(project: site(app)));
      final photos = find.text('Rebar work on the slab');
      await app.tap(photos.first);
      expect(find.byType(Slider), findsNothing);
      await app.tap(photos.last);
      expect(find.text(app.t('timeline.compare')), findsOneWidget);
      expect(find.byType(Slider), findsOneWidget);
    });

    check('a photo of a log can be drawn on', (app) async {
      await show(app, LogScreen(app.review));
      await app.tap(find.text('Rebar work on the slab'));
      await app.tap(app.t('marks.start'));
      expect(find.byType(MarksScreen), findsOneWidget);
    });
  });
}
