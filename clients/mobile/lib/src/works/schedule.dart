import 'dart:math';

import '../base.dart';
import '../form.dart';
import '../projects.dart';
import '../today.dart';
import 'book.dart';
import 'chart.dart';
import 'figure.dart';
import 'known.dart';
import 'links.dart';
import 'pieces.dart';
import 'project.dart';
import 'record.dart';
import 'record_form.dart';

/// Which work when, what comes after what, and how far each is.
class ScheduleScreen extends StatefulWidget {
  const ScheduleScreen({this.project, super.key});

  final String? project;

  @override
  State<ScheduleScreen> createState() => _ScheduleScreenState();
}

class _ScheduleScreenState extends State<ScheduleScreen> {
  late String? _project = widget.project;
  late String _tab = Site.read(context).works.has('schedule') ? 'plan' : 'tasks';

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, projects = site.store.projects();
    final project = _project ?? (projects.isEmpty ? null : likelyProject(site.store).id);
    if (project == null) {
      return Screen(
        title: t('schedule.title'),
        children: [
          Empty(
            t('today.no_projects'),
            action: Press(t('nav.projects'), onPressed: () => go(context, const ProjectsScreen())),
          ),
        ],
      );
    }
    return Screen(
      title: t('schedule.title'),
      note: t('schedule.note'),
      onRefresh: () => refresh(site),
      children: [
        ProjectPick(value: project, onChanged: (value) => setState(() => _project = value)),
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 14),
          child: Wrap(
            spacing: 8,
            runSpacing: 4,
            children: [
              for (final name in const ['plan', 's_curve', 'phase_grid', 'lookahead', 'tasks'])
                ChoiceChip(
                  label: Text(t('schedule.$name')),
                  materialTapTargetSize: MaterialTapTargetSize.padded,
                  selected: _tab == name,
                  onSelected: (_) => setState(() => _tab = name),
                ),
            ],
          ),
        ),
        if (_tab != 'tasks' && !site.works.has('schedule'))
          const NotInPlan()
        else
          switch (_tab) {
            'plan' => _Plan(project, key: ValueKey(project)),
            'tasks' => _Tasks(project),
            _ => Known(
              key: ValueKey('$_tab/$project'),
              ask: (works) => works.figure(_tab, project: project),
              builder: (context, figure) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [if (_tab == 'phase_grid') _Tiles(figure), FigureView(figure)],
              ),
            ),
          },
      ],
    );
  }
}

/// A new record of a kind, where the person may add one.
class AddButton extends StatelessWidget {
  const AddButton(this.kind, this.label, {this.project, super.key});

  final String kind;
  final String label;
  final String? project;

  @override
  Widget build(BuildContext context) => WithKinds(
    waiting: const SizedBox.shrink(),
    builder: (context, kinds) => kinds[kind] == null || !Site.of(context).adds(kinds[kind]!)
        ? const SizedBox.shrink()
        : Press(
            label,
            icon: Icons.add,
            onPressed: () => add(context, RecordFormScreen(kind, project: project)),
          ),
  );
}

/// The parts of the work as a coloured sheet: the fuller, the further.
class _Tiles extends StatelessWidget {
  const _Tiles(this.figure);

  final Figure figure;

  @override
  Widget build(BuildContext context) {
    final t = context.t, rows = figure.tables.firstOrNull?.rows ?? const <Json>[];
    if (rows.isEmpty || !rows.first.containsKey('done')) {
      return const SizedBox.shrink();
    }
    final color = chartColors(context).first;
    return Padding(
      padding: const EdgeInsets.only(bottom: 20),
      child: Grid(
        least: 130,
        gap: 8,
        children: [
          for (final row in rows)
            Material(
              color: context.tones.sheet,
              clipBehavior: Clip.antiAlias,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
                side: BorderSide(color: row['tone'] == 'bad' ? context.tones.stop : context.tones.line),
              ),
              child: InkWell(
                onTap: row['href'] == null ? null : () => follow(context, row['href'] as String),
                child: Stack(
                  children: [
                    Positioned.fill(
                      child: Align(
                        alignment: Alignment.bottomCenter,
                        child: FractionallySizedBox(
                          heightFactor: (((row['done'] as num?) ?? 0) / 100).clamp(0, 1).toDouble(),
                          widthFactor: 1,
                          child: ColoredBox(color: color.withValues(alpha: 0.28)),
                        ),
                      ),
                    ),
                    MergeSemantics(
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(minHeight: 92),
                        child: Padding(
                          padding: const EdgeInsets.all(10),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text('${row['phase'] ?? ''}', style: context.styles.titleSmall!.copyWith(fontSize: 14)),
                              Text(
                                [
                                  show(t, 'percent', row['done'] ?? 0),
                                  if (row['tone'] == 'bad') t('schedule.late'),
                                ].join(' · '),
                                style: const TextStyle(fontWeight: FontWeight.w600),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _Plan extends StatelessWidget {
  const _Plan(this.project, {super.key});

  final String project;

  @override
  Widget build(BuildContext context) {
    final t = context.t, site = Site.of(context);
    return Known(
      ask: (works) => works.every('activity', project),
      builder: (context, activities) => Known(
        ask: (works) => works.every('milestone', project),
        builder: (context, milestones) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            if (activities.items.isEmpty)
              Empty(
                t('schedule.empty'),
                text: t('schedule.empty_note'),
                action: (site.rights?.planWrite ?? false) && site.running
                    ? Press(t('template.choose'), onPressed: () => go(context, ProjectScreen(project)))
                    : null,
              )
            else
              _Gantt(activities.items, milestones.items),
            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                AddButton('activity', t('schedule.add_activity'), project: project),
                AddButton('milestone', t('schedule.add_milestone'), project: project),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Gantt extends StatefulWidget {
  const _Gantt(this.activities, this.milestones);

  final List<RecordLine> activities;
  final List<RecordLine> milestones;

  @override
  State<_Gantt> createState() => _GanttState();
}

class _GanttState extends State<_Gantt> {
  double _scale = 1;
  final _side = ScrollController();
  bool _placed = false;

  @override
  void dispose() {
    _side.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, tones = context.tones, colors = chartColors(context);
    final (activities, milestones) = (widget.activities, widget.milestones);
    final today = dayOf(clock.now()), span = planSpan(activities, milestones, today);
    final px = max(2.0, 520 / span.days) * _scale;
    // The names keep their room when somebody uses large letters.
    final row = max(48.0, MediaQuery.textScalerOf(context).scale(44));
    double x(Object? date) => (dayNumber('$date') - span.from) * px;
    if (!_placed) {
      _placed = true;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_side.hasClients) {
          _side.jumpTo((x(today) - 80).clamp(0, _side.position.maxScrollExtent));
        }
      });
    }
    bool late(RecordLine one) =>
        ((one.data['progress'] as num?) ?? 0) < 100 && '${one.data['ends']}'.compareTo(today) < 0;
    Widget name(RecordLine one, String extra) => InkWell(
      onTap: () => go(context, one.kind == 'activity' ? _Activity(one) : RecordScreen(one.id)),
      child: Semantics(
        button: true,
        label: one.kind == 'activity'
            ? '${one.title}, ${t.date('${one.data['starts']}')} – ${t.date('${one.data['ends']}')}, $extra'
            : '${one.title}, ${t.date('${one.data['date']}')}, $extra',
        excludeSemantics: true,
        child: Container(
          height: row,
          padding: const EdgeInsets.symmetric(horizontal: 10),
          decoration: BoxDecoration(
            border: Border(bottom: BorderSide(color: tones.line)),
          ),
          alignment: AlignmentDirectional.centerStart,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                one.title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: context.styles.bodySmall!.copyWith(color: tones.ink, fontWeight: FontWeight.w500, height: 1.3),
              ),
              Text(
                extra,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: context.styles.bodySmall!.copyWith(fontSize: 12, height: 1.3),
              ),
            ],
          ),
        ),
      ),
    );
    Widget key(Widget sign, String words) => Row(
      mainAxisSize: MainAxisSize.min,
      spacing: 6,
      children: [
        sign,
        Text(words, style: context.styles.bodySmall),
      ],
    );
    Widget box(Color color, {double width = 18, double height = 10, Color? edge}) => Container(
      width: width,
      height: height,
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(2),
        border: edge == null ? null : Border.all(color: edge),
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        Wrap(
          spacing: 16,
          runSpacing: 6,
          children: [
            key(box(colors[0]), t('schedule.done')),
            key(box(tones.edge, height: 4), t('schedule.first_plan')),
            key(box(tones.stopWash, edge: tones.stop), t('schedule.late')),
            key(Transform.rotate(angle: pi / 4, child: box(colors[1], width: 10)), t('schedule.milestone')),
          ],
        ),
        Sheet(
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  width: 132,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Container(height: 32, color: tones.sunk),
                      for (final one in activities)
                        name(
                          one,
                          '${show(t, 'percent', one.data['progress'] ?? 0)} · ${t('schedule.days', {'n': (one.data['days'] as num?) ?? 0})}',
                        ),
                      for (final one in milestones) name(one, one.statusLabel),
                    ],
                  ),
                ),
                Expanded(
                  child: ExcludeSemantics(
                    child: SingleChildScrollView(
                      controller: _side,
                      scrollDirection: Axis.horizontal,
                      child: GestureDetector(
                        onTapUp: (touch) {
                          final n = (touch.localPosition.dy - 32) ~/ row;
                          final all = [...activities, ...milestones];
                          if (touch.localPosition.dy > 32 && n < all.length) {
                            go<void>(
                              context,
                              n < activities.length ? _Activity(all[n]) : RecordScreen(all[n].id),
                            ).ignore();
                          }
                        },
                        child: CustomPaint(
                          size: Size(span.days * px, 32 + row * (activities.length + milestones.length)),
                          painter: _Bars(
                            activities: activities,
                            milestones: milestones,
                            months: [for (final month in span.months) (at: month.at * px, name: t.month(month.date))],
                            today: x(today),
                            now: today,
                            row: row,
                            px: px,
                            x: x,
                            late: late,
                            tones: tones,
                            colors: colors,
                            style: context.styles.bodySmall!.copyWith(fontSize: 12, height: 1.2),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
        Row(
          spacing: 8,
          children: [
            Text(t('schedule.zoom'), style: context.styles.bodySmall),
            Expanded(
              child: Slider(
                value: _scale,
                min: 1,
                max: 8,
                semanticFormatterCallback: (value) => '${(value * 100).round()}%',
                onChanged: (value) => setState(() => _scale = value),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _Bars extends CustomPainter {
  const _Bars({
    required this.activities,
    required this.milestones,
    required this.months,
    required this.today,
    required this.now,
    required this.row,
    required this.px,
    required this.x,
    required this.late,
    required this.tones,
    required this.colors,
    required this.style,
  });

  final List<RecordLine> activities, milestones;
  final List<({double at, String name})> months;
  final double today, row, px;
  final String now;
  final double Function(Object? date) x;
  final bool Function(RecordLine one) late;
  final Tones tones;
  final List<Color> colors;
  final TextStyle style;

  static const _head = 32.0;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.drawRect(Rect.fromLTWH(0, 0, size.width, _head), Paint()..color = tones.sunk);
    final line = Paint()..color = tones.line;
    var free = 0.0;
    for (final (n, month) in months.indexed) {
      canvas.drawLine(Offset(month.at, 0), Offset(month.at, size.height), line);
      final words = TextPainter(
        text: TextSpan(text: month.name, style: style),
        textDirection: TextDirection.ltr,
      )..layout();
      final next = n + 1 < months.length ? months[n + 1].at : size.width;
      // A month needs room for its name.
      if (month.at >= free && (n > 0 || next - month.at > words.width + 6)) {
        words.paint(canvas, Offset(month.at + 4, 8));
        free = month.at + words.width + 12;
      }
    }
    for (var n = 1; n <= activities.length + milestones.length; n++) {
      canvas.drawLine(Offset(0, _head + n * row - 0.5), Offset(size.width, _head + n * row - 0.5), line);
    }
    final places = {for (final (n, one) in activities.indexed) one.id: n};
    final link = Paint()
      ..color = tones.edge
      ..style = PaintingStyle.stroke;
    for (final (n, one) in activities.indexed) {
      for (final id in ((one.data['after'] as List?) ?? const []).cast<String>()) {
        final before = places[id];
        if (before == null) {
          continue;
        }
        final (x1, y1) = (x(activities[before].data['ends']) + px, _head + before * row + row / 2);
        final (x2, y2) = (x(one.data['starts']), _head + n * row + row / 2);
        canvas.drawPath(
          Path()
            ..moveTo(x1, y1)
            ..lineTo(x1 + 5, y1)
            ..lineTo(x1 + 5, y2 + (y1 < y2 ? -14 : 14))
            ..lineTo(x2 - 5, y2 + (y1 < y2 ? -14 : 14))
            ..lineTo(x2 - 5, y2)
            ..lineTo(x2, y2)
            ..moveTo(x2 - 4, y2 - 3)
            ..lineTo(x2, y2)
            ..lineTo(x2 - 4, y2 + 3),
          link,
        );
      }
    }
    for (final (n, one) in activities.indexed) {
      final top = _head + n * row, left = x(one.data['starts']);
      final width = max(px * ((one.data['days'] as num?) ?? 1), 6.0),
          done = ((one.data['progress'] as num?) ?? 0) / 100;
      final bar = RRect.fromLTRBR(left, top + row / 2 - 10, left + width, top + row / 2 + 10, const Radius.circular(4));
      canvas
        ..drawRRect(bar, Paint()..color = late(one) ? tones.stopWash : tones.goodWash)
        ..save()
        ..clipRRect(bar)
        ..drawRect(Rect.fromLTWH(left, bar.top, width * done.clamp(0, 1), 20), Paint()..color = colors[0])
        ..restore()
        ..drawRRect(
          bar.deflate(0.5),
          Paint()
            ..color = late(one) ? tones.stop : colors[0]
            ..style = PaintingStyle.stroke,
        );
      final (from, to) = (one.data['base_starts'], one.data['base_ends']);
      if (from != null && to != null && (from != one.data['starts'] || to != one.data['ends'])) {
        canvas.drawRect(
          Rect.fromLTWH(x(from), top + row - 9, max(4, x(to) - x(from) + px), 4),
          Paint()..color = tones.edge,
        );
      }
    }
    for (final (n, one) in milestones.indexed) {
      final date = '${one.data['date']}';
      final place = Offset(x(date), _head + (activities.length + n + 0.5) * row);
      canvas.drawPath(
        Path()..addPolygon([
          place.translate(0, -9),
          place.translate(9, 0),
          place.translate(0, 9),
          place.translate(-9, 0),
        ], true),
        Paint()
          ..color = one.status == 'reached'
              ? colors[0]
              : date.compareTo(now) < 0
              ? tones.stop
              : colors[1],
      );
    }
    for (var y = _head; y < size.height; y += 7) {
      canvas.drawLine(
        Offset(today, y),
        Offset(today, min(y + 4, size.height)),
        Paint()
          ..color = tones.stop
          ..strokeWidth = 1.5,
      );
    }
  }

  @override
  bool shouldRepaint(_Bars old) => true;
}

/// How far one piece of work is, and when it is done.
class _Activity extends StatelessWidget {
  const _Activity(this.one);

  final RecordLine one;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final whole = Press(t('works.open_whole'), look: Look.quiet, onPressed: () => go(context, RecordScreen(one.id)));
    if (!site.running || site.tooOld || !(site.rights?.planWrite ?? false)) {
      return Screen(
        title: one.title,
        children: [
          Facts([
            (t('schedule.starts'), t.date('${one.data['starts']}')),
            (t('schedule.progress'), show(t, 'percent', one.data['progress'] ?? 0)),
          ]),
          const SizedBox(height: 12),
          whole,
        ],
      );
    }
    return FormPage(
      title: one.title,
      above: Text('${t.date('${one.data['starts']}')} – ${t.date('${one.data['ends']}')}'),
      values: {
        for (final name in const ['progress', 'starts', 'days']) name: one.data[name],
      },
      fields: [
        Field(
          'progress',
          t('schedule.progress'),
          kind: Input.number,
          optional: true,
          hint: t('schedule.progress_hint'),
        ),
        Field('starts', t('schedule.starts'), kind: Input.date),
        Field('days', t('schedule.length'), kind: Input.number),
      ],
      below: (context, _) => Align(alignment: AlignmentDirectional.centerStart, child: whole),
      onSend: (values) =>
          site.works.put((client) => client.updateRecord(one.id, {'data': values, 'lock_version': one.lockVersion})),
    );
  }
}

class _Tasks extends StatelessWidget {
  const _Tasks(this.project);

  final String project;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    Widget list(List<RecordLine> items) => items.isEmpty
        ? Empty(t('works.nothing'))
        : RecordList([for (final one in items) (one, (one.refs[one.data['person']] as Json?)?['title'] as String?)]);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Section(
          title: t('schedule.open_tasks'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              Known(
                ask: (works) => works.every('task', project),
                builder: (context, tasks) => list([
                  for (final one in tasks.items)
                    if (one.status != 'closed') one,
                ]),
              ),
              AddButton('task', t('schedule.add_task'), project: project),
            ],
          ),
        ),
        Section(
          title: t('schedule.milestones'),
          child: Known(
            ask: (works) => works.every('milestone', project),
            builder: (context, milestones) => list(milestones.items),
          ),
        ),
      ],
    );
  }
}
