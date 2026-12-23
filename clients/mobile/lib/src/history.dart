import 'base.dart';
import 'form.dart';
import 'log.dart';
import 'today.dart';

/// Every log, from the copy on this phone: a month at a glance, and a list with filters.
class HistoryScreen extends StatefulWidget {
  const HistoryScreen({super.key});

  @override
  State<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends State<HistoryScreen> {
  late DateTime _month = _first(clock.now().toUtc().add(dhaka));
  String? _project, _status, _day;
  int _shown = 30;

  static DateTime _first(DateTime day) => DateTime.utc(day.year, day.month);
  static String _text(DateTime day) => day.toIso8601String().substring(0, 10);

  @override
  Widget build(BuildContext context) {
    final store = Site.of(context).store, t = context.t;
    final last = DateTime.utc(_month.year, _month.month + 1, 0);
    final month = store.lines(project: _project, from: _text(_month), to: _text(last));
    final list = store.lines(
      project: _project,
      statuses: _status == null ? null : {_status!},
      day: _day,
      limit: _shown + 1,
    );
    final filtered = _project != null || _status != null || _day != null;
    return Screen(
      title: t('nav.history'),
      onRefresh: Site.of(context).engine.run,
      children: [
        Section(
          note: t('history.note'),
          child: _Month(
            month: _month,
            logs: month,
            chosen: _day,
            onDay: (day) => setState(() => _day = day == _day ? null : day),
            onMonth: (by) => setState(() {
              _month = DateTime.utc(_month.year, _month.month + by);
              _day = null;
            }),
          ),
        ),
        Section(
          title: t('history.list'),
          action: filtered
              ? Press(
                  t('history.clear'),
                  look: Look.quiet,
                  onPressed: () => setState(() {
                    _project = _status = _day = null;
                  }),
                )
              : null,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              LayoutBuilder(
                builder: (context, box) {
                  final wide = box.maxWidth > 520 && MediaQuery.textScalerOf(context).scale(16) < 22;
                  final filters = [
                    _filter(t('field.project'), _project, [
                      for (final one in store.projects(all: true)) (one.id, t.project(one.nameBn, one.nameEn)),
                    ], (value) => _project = value),
                    _filter(
                      t('field.status'),
                      _status,
                      choices(t, 'status', const ['draft', 'processing', 'review', 'pending_approval', 'approved']),
                      (value) => _status = value,
                    ),
                  ];
                  return wide
                      ? Row(spacing: 12, children: [for (final one in filters) Expanded(child: one)])
                      : Column(spacing: 12, children: filters);
                },
              ),
              if (list.isEmpty)
                Empty(t(filtered ? 'history.nothing' : 'history.none'))
              else
                LogList(list.take(_shown).toList()),
              if (list.length > _shown) Press(t('history.older'), onPressed: () => setState(() => _shown += 30)),
            ],
          ),
        ),
      ],
    );
  }

  Widget _filter(String label, String? value, List<(String, String)> options, ValueChanged<String?> set) => Labelled(
    label,
    Pick(
      value: value,
      none: context.t('history.all'),
      options: options,
      onChanged: (value) => setState(() => set(value)),
    ),
  );
}

class _Month extends StatelessWidget {
  const _Month({
    required this.month,
    required this.logs,
    required this.chosen,
    required this.onDay,
    required this.onMonth,
  });

  final DateTime month;
  final List<Line> logs;
  final String? chosen;
  final ValueChanged<String> onDay;
  final ValueChanged<int> onMonth;

  @override
  Widget build(BuildContext context) {
    final t = context.t, tones = context.tones;
    // The week starts on Saturday in Bangladesh.
    final before = (month.weekday + 1) % 7;
    final days = DateTime.utc(month.year, month.month + 1, 0).day;
    final today = dayOf(clock.now());
    Widget cell(int number) {
      if (number < 1 || number > days) {
        return const SizedBox.shrink();
      }
      final day = _HistoryScreenState._text(DateTime.utc(month.year, month.month, number));
      final here = [
        for (final log in logs)
          if (log.date == day) log,
      ];
      final done = here.isNotEmpty && here.every((log) => log.status == 'approved');
      final (color, mark) = here.isEmpty
          ? (Colors.transparent, null)
          : done
          ? (tones.goodWash, Icon(Icons.check, size: 14, color: tones.good))
          : (tones.gapWash, Icon(Icons.edit_outlined, size: 14, color: tones.gap));
      final open = here.isEmpty ? null : () => here.length == 1 ? go(context, LogScreen(here.first.id)) : onDay(day);
      return Semantics(
        container: true,
        button: here.isNotEmpty,
        onTap: open,
        selected: chosen == day,
        label:
            '${t.date(day)}${here.isEmpty ? '' : ', ${here.map((log) => t.label('status', log.status)).toSet().join(', ')}'}',
        excludeSemantics: true,
        child: Padding(
          padding: const EdgeInsets.all(2),
          child: Material(
            color: color,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(10),
              side: chosen == day
                  ? BorderSide(color: tones.teal, width: 2)
                  : day == today
                  ? BorderSide(color: tones.edge)
                  : BorderSide.none,
            ),
            child: InkWell(
              borderRadius: BorderRadius.circular(10),
              onTap: open,
              child: Center(
                child: FittedBox(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(t.num_(number), style: TextStyle(height: 1.2, color: here.isEmpty ? tones.soft : tones.ink)),
                      ?mark,
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      );
    }

    return Sheet(
      padding: const EdgeInsets.all(8),
      children: [
        Column(
          children: [
            Row(
              children: [
                IconButton(
                  icon: const Icon(Icons.chevron_left),
                  tooltip: t('history.month_before'),
                  onPressed: () => onMonth(-1),
                ),
                Expanded(
                  child: Text(
                    t.month(_HistoryScreenState._text(month)),
                    textAlign: TextAlign.center,
                    style: context.styles.titleSmall,
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.chevron_right),
                  tooltip: t('history.month_after'),
                  onPressed: () => onMonth(1),
                ),
              ],
            ),
            ExcludeSemantics(
              child: Row(
                children: [
                  for (final day in const ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'])
                    Expanded(
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(t('weekdays.$day'), style: context.styles.bodySmall),
                      ),
                    ),
                ],
              ),
            ),
            for (var week = 0; week * 7 < before + days; week++)
              SizedBox(
                height: 52,
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (var n = 1; n <= 7; n++) Expanded(child: cell(week * 7 + n - before))],
                ),
              ),
          ],
        ),
      ],
    );
  }
}
