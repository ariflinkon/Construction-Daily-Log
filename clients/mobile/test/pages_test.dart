import 'dart:ui' show SemanticsAction, Tristate;

import 'package:flutter/semantics.dart' show SemanticsNode;
import 'package:flutter_test/flutter_test.dart';
import 'package:sitelog/src/base.dart';
import 'package:sitelog/src/capture.dart';
import 'package:sitelog/src/log.dart';
import 'package:sitelog/src/more.dart';
import 'package:sitelog/src/projects.dart';
import 'package:sitelog/src/report.dart';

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

void main() {
  final pages = <String, (double, Future<void> Function(App app))>{
    'today': (900, (app) async {}),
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
    'more': (700, (app) => app.tap(app.t('nav.more'))),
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
          await expectLater(tester, meetsGuideline(textContrastGuideline));
          expect(_deafButtons(tester), isEmpty, reason: 'A screen reader names these, but cannot press them.');
          await app.close();
        }),
      );
    }
  }
}
