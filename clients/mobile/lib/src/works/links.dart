import '../base.dart';
import '../capture.dart';
import '../history.dart';
import '../log.dart';
import '../more.dart';
import 'attendance.dart';
import 'book.dart';
import 'boq.dart';
import 'calculator.dart';
import 'drawing.dart';
import 'figure.dart';
import 'pieces.dart';
import 'project.dart';
import 'record.dart';
import 'record_form.dart';
import 'schedule.dart';
import 'timeline.dart';

/// The page of the app for an address of the website. Null for what only the website has.
Widget? pageOf(String href) {
  final address = Uri.parse(href);
  final path = [...address.pathSegments.where((part) => part.isNotEmpty)];
  // The second one is from before the move. What was kept on the phone then still has it.
  if (const ['construction-management', 'sitelog'].contains(path.firstOrNull)) {
    path.removeAt(0);
  }
  final asked = address.queryParameters, project = asked['project_id'];
  return switch (path) {
    ['records', final id] => RecordScreen(id),
    ['drawings', final id] => DrawingScreen(id),
    ['books', final kind] when asked.containsKey('new') || asked.containsKey('from_id') => RecordFormScreen(
      kind,
      project: project,
      from: asked['from_id'],
    ),
    ['books', final kind] => BookScreen(
      kind,
      project: project,
      status: asked['status'],
      party: asked['party_id'],
      ref: asked['ref_id'],
    ),
    ['figures', final name] => FigureScreen(
      name,
      project: project,
      from: asked['from'],
      to: asked['to'],
      subject: asked['subject_id'],
    ),
    ['projects', final id] => ProjectScreen(id),
    ['logs', 'new'] => CaptureScreen(project: project),
    ['logs', final id] => LogScreen(id),
    ['logs' || 'history'] => const HistoryScreen(),
    ['attendance'] => AttendanceScreen(project: project),
    ['schedule'] => ScheduleScreen(project: project),
    ['timeline'] => TimelineScreen(project: project),
    ['calculator'] => const CalculatorScreen(),
    ['boq', 'import'] => BoqScreen(project: project),
    ['materials'] => const MaterialsScreen(),
    ['summaries'] => const SummariesScreen(),
    _ => null,
  };
}

/// Follows a link that the server gave.
Future<void> follow(BuildContext context, String href) async {
  final handover = RegExp(r'/projects/([^/?]+)/handover').firstMatch(href);
  if (handover != null) {
    final site = Site.read(context), asked = Uri.parse(href).queryParameters;
    final part = int.tryParse(asked['part'] ?? '');
    say(context, site.texts('common.loading'));
    try {
      await hand(
        context,
        'handover${part == null ? '' : '-$part'}.zip',
        () => site.client.handover(handover[1]!, part: part, language: site.texts.locale),
      );
    } on ApiError catch (error) {
      if (context.mounted) {
        say(context, error.text(site.texts.locale));
      }
    }
    return;
  }
  final page = pageOf(href);
  if (page != null) {
    final saved = await go<Object>(context, page);
    if (saved is Saved && context.mounted) {
      await after(context, saved);
    }
  }
}

/// Opens a form, and what came of it.
Future<void> add(BuildContext context, RecordFormScreen form) async {
  final saved = await go<Saved>(context, form);
  if (saved != null && context.mounted) {
    await after(context, saved);
  }
}

Future<void> after(BuildContext context, Saved saved) async {
  final record = saved.record;
  if (record == null) {
    say(context, context.t('app.paper_waits'));
  } else {
    await go<void>(context, record.kind == 'drawing' ? DrawingScreen(record.id) : RecordScreen(record.id));
  }
}
