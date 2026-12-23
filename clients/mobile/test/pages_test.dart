import 'dart:ui' show SemanticsAction, Tristate;

import 'package:flutter/semantics.dart' show SemanticsNode;
import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog/src/base.dart';
import 'package:sitelog/src/capture.dart';
import 'package:sitelog/src/log.dart';
import 'package:sitelog/src/more.dart';
import 'package:sitelog/src/projects.dart';
import 'package:sitelog/src/report.dart';
import 'package:sitelog/src/works/attendance.dart';
import 'package:sitelog/src/works/book.dart';
import 'package:sitelog/src/works/boq.dart';
import 'package:sitelog/src/works/calculator.dart';
import 'package:sitelog/src/works/drawing.dart';
import 'package:sitelog/src/works/figure.dart';
import 'package:sitelog/src/works/marks.dart';
import 'package:sitelog/src/works/menu.dart';
import 'package:sitelog/src/works/pieces.dart' show WideTable;
import 'package:sitelog/src/works/project.dart';
import 'package:sitelog/src/works/record.dart';
import 'package:sitelog/src/works/record_form.dart';
import 'package:sitelog/src/works/schedule.dart';
import 'package:sitelog/src/works/timeline.dart';

import 'harness.dart';

Future<void> _show(App app, Widget page) async {
  Navigator.of(app.tester.element(find.byType(Scaffold).last))
      .push<void>(MaterialPageRoute(builder: (_) => page))
      .ignore();
  await app.settle();
}

List<String> _deafButtons(WidgetTester tester) {
  final found = <String>[];
  bool look(SemanticsNode node) {
    final data = node.getSemanticsData();
    if (data.flagsCollection.isButton &&
        data.flagsCollection.isEnabled != Tristate.isFalse &&
        !data.hasAction(SemanticsAction.tap)) {
      found.add(data.label);
    }
    node.visitChildren(look);
    return true;
  }

  look(tester.binding.renderViews.first.owner!.semanticsOwner!.rootSemanticsNode!);
  return found;
}

/// Each page in every language, colour and size of letters, two values at a time. What does not fit fails by itself.
const looks = [('bn', 'light', 1.0), ('en', 'dark', 1.0), ('en', 'light', 2.0), ('bn', 'dark', 2.0)];

String site(App app) => app.store.projects().firstWhere((one) => one.code != 'MGS').id;

void main() {
  final pages = <String, (double, Future<void> Function(App app))>{
    'today': (1900, (app) async {}),
    'capture': (1200, (app) => _show(app, const CaptureScreen())),
    // With only a free key for the AI: no recording, and the note comes first.
    'capture_note': (
      1100,
      (app) async {
        allow(app.server, app.store, 'text', free: true);
        await _show(app, CaptureScreen(project: app.store.projects().firstWhere((one) => one.code == 'MGS').id));
      },
    ),
    'log': (2300, (app) => _show(app, LogScreen(app.review))),
    'approved': (2300, (app) => _show(app, LogScreen(app.approved))),
    'report': (900, (app) => _show(app, ReportScreen(app.approved))),
    'history': (900, (app) => app.tap(app.t('nav.history'))),
    'menu': (1300, (app) => app.tap(app.t('app.menu_all'))),
    'money': (1500, (app) => app.tap(app.t('app.menu_money'))),
    'people': (1300, (app) => _show(app, const AreaScreen(Area.people))),
    'dashboard': (2300, (app) => app.tap(app.t('nav.overview'))),
    'project_page': (2300, (app) => _show(app, ProjectScreen(site(app)))),
    'book': (900, (app) => _show(app, BookScreen('bill', project: site(app)))),
    'record': (1900, (app) => _show(app, RecordScreen(made('bill')))),
    'record_form': (1900, (app) => _show(app, RecordFormScreen('expense', project: site(app)))),
    'record_lines': (2300, (app) => _show(app, RecordFormScreen('grn', project: site(app)))),
    'letter': (1700, (app) => _show(app, LetterScreen(project: site(app)))),
    'figure': (1500, (app) => _show(app, FigureScreen('profit', project: site(app)))),
    'figure_chart': (1500, (app) => _show(app, FigureScreen('s_curve', project: site(app)))),
    'attendance': (1500, (app) => _show(app, AttendanceScreen(project: site(app)))),
    'schedule': (1500, (app) => _show(app, ScheduleScreen(project: site(app)))),
    'schedule_grid': (
      1300,
      (app) async {
        await _show(app, ScheduleScreen(project: site(app)));
        await app.tap(app.t('schedule.phase_grid'));
      },
    ),
    'boq': (900, (app) => _show(app, BoqScreen(project: site(app)))),
    'calculator': (1900, (app) => _show(app, const CalculatorScreen())),
    'drawing': (1300, (app) => _show(app, DrawingScreen(made('drawing')))),
    'marks': (900, (app) => _show(app, MarksScreen(app.store.log(app.review)!.photos.first))),
    'timeline': (
      1900,
      (app) async {
        await _show(app, TimelineScreen(project: site(app)));
        final photos = find.text(app.t('timeline.no_caption'));
        if (photos.evaluate().length > 1) {
          await app.tap(photos.first);
          await app.tap(photos.last);
        }
      },
    ),
    'news': (700, (app) => _show(app, const NewsScreen())),
    'materials': (1000, (app) => _show(app, const MaterialsScreen())),
    'summaries': (700, (app) => _show(app, const SummariesScreen())),
    'projects': (700, (app) => _show(app, const ProjectsScreen())),
    'project': (1300, (app) => _show(app, ProjectForm(project: app.store.projects().first.id))),
    'settings': (1900, (app) => _show(app, const SettingsScreen())),
    'conflict': (
      900,
      (app) async {
        final log = app.store.log(app.review)!, row = log.items.workDone.first;
        final theirs = {
          ...row.json,
          'data': {...row.json['data'] as Json, 'quantity': 400},
          'lock_version': 2,
        };
        app.server.answers['PATCH /items/${row.id}'] = (_) => throw ApiError('CONFLICT', details: {'current': theirs});
        app.server.answers['GET /logs/${log.id}'] = (_) {
          final now = readSample()['changes'] as Json;
          final json = (now['changes'] as List)
              .cast<Json>()
              .map((one) => one['data'] as Json)
              .firstWhere((one) => one['id'] == log.id);
          ((json['items'] as Json)['work_done'] as List)[0] = theirs;
          return json;
        };
        app.site.work.editRow(log, row.json, {'quantity': 300});
        await _show(app, LogScreen(app.review));
      },
    ),
  };
  testWidgets('sign in', (tester) async {
    final app = await App.open(tester, signedIn: false);
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/sign_in.png'));
    await app.close();
  });

  for (final MapEntry(key: name, value: (height, open)) in pages.entries) {
    for (final (locale, theme, scale) in looks) {
      testWidgets(
        '$name $locale $theme ${scale.toInt()}',
        (tester) => onSampleDay(() async {
          final app = await App.open(
            tester,
            locale: locale,
            theme: theme,
            scale: scale,
            size: Size(360, height * (scale == 1 ? 1 : 2)),
          );
          await open(app);
          await expectLater(
            find.byType(MaterialApp),
            matchesGoldenFile('goldens/${name}_${locale}_${theme}_${scale.toInt()}.png'),
          );
          // Seven days of 48 do not fit beside each other on a small phone. Apple asks for 44, and the list has every log too.
          await expectLater(
            tester,
            meetsGuideline(
              name == 'history'
                  ? const MinimumTapTargetGuideline(size: Size(44, 48), link: 'the width of a week')
                  : androidTapTargetGuideline,
            ),
          );
          await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
          // A lone thin digit beside the line of a table has fewer pixels than the line. Longer tables on other pages
          // measure that ink, and here everything but the table is measured.
          await expectLater(
            tester,
            meetsGuideline(
              const {'project_page', 'schedule_grid'}.contains(name)
                  ? CustomMinimumContrastGuideline(
                      finder: find.byElementPredicate(
                        (one) => one.widget is Text && one.findAncestorWidgetOfExactType<WideTable>() == null,
                      ),
                    )
                  : textContrastGuideline,
            ),
          );
          expect(app.server.unknown, isEmpty, reason: 'The sample has no answer for these.');
          expect(_deafButtons(tester), isEmpty, reason: 'A screen reader names these, but cannot press them.');
          await app.close();
        }),
      );
    }
  }
}
