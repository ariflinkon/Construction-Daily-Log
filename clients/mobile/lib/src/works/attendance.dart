import '../base.dart';
import '../form.dart';
import '../projects.dart';
import '../today.dart';
import 'figure.dart';
import 'links.dart';
import 'pieces.dart';
import 'record_form.dart';

/// The muster roll of one day: one press for each worker.
class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({this.project, super.key});

  final String? project;

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  late final Site _site = Site.read(context);
  late String? _project = widget.project ?? (_site.store.projects().isEmpty ? null : likelyProject(_site.store).id);
  String _day = dayOf(clock.now());
  Record? _record;
  List<Json>? _lines;
  Json _refs = {};
  String? _problem;
  int _asked = 0;
  bool _changed = false, _busy = false, _later = false;

  Texts get _t => _site.texts;
  bool get _seesMoney => _site.rights?.moneySee ?? false;
  bool get _mayWrite => _site.running && !_site.tooOld && (_site.rights?.peopleWrite ?? false);
  bool get _locked => !_mayWrite || _record?.can.change == false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final asked = ++_asked, project = _project, day = _day, works = _site.works;
    setState(() {
      _lines = null;
      _problem = null;
      _changed = false;
      _later = false;
    });
    if (project == null) {
      return;
    }
    Record? record;
    List<Json>? lines;
    Json refs = {};
    String? problem;
    var later = false;
    try {
      final found = await works.fresh(works.records(Filter('attendance', project: project, from: day, to: day)));
      final line = found.items.firstOrNull;
      record = line == null ? null : await works.fresh(works.record(line.id));
      final have = ((record?.lines['workers'] as List?) ?? const []).cast<Json>();
      if (_mayWrite) {
        // Workers who came to the list later are offered too.
        final start = await works.fresh(works.prefill('attendance', project: project));
        final rest = [
          if (record?.can.change != false)
            for (final one in ((start.lines['workers'] as List?) ?? const []).cast<Json>())
              if (!have.any((other) => other['worker'] == one['worker'])) one,
        ];
        lines = [
          for (final one in have) {...one},
          for (final one in rest) {...one, if (record != null) 'day': null},
        ];
        refs = {...start.refs, ...?record?.refs};
      } else {
        (lines, refs) = (have, record?.refs ?? {});
      }
    } on ApiError catch (error) {
      final start = error.passing ? works.kept(works.prefill('attendance', project: project))?.$1 : null;
      if (start == null || !_mayWrite) {
        problem = error.text(_t.locale);
      } else {
        // On a site without a network the names of the last time are enough. The server decides later.
        lines = [
          for (final one in ((start.lines['workers'] as List?) ?? const []).cast<Json>()) {...one},
        ];
        refs = start.refs;
        later = true;
      }
    }
    if (mounted && asked == _asked) {
      setState(() {
        _record = record;
        _lines = lines;
        _refs = refs;
        _problem = problem;
        _later = later;
      });
    }
  }

  Future<void> _save() async {
    final lines = [
      for (final line in _lines!)
        if (line['day'] != null)
          {
            'worker': line['worker'],
            'day': line['day'],
            'overtime': switch (line['overtime']) {
              final String typed => readNumber(typed).value,
              final other => other,
            },
            'note': line['note'],
            if (_seesMoney || _record == null) ...{'wage': line['wage'], 'overtime_rate': line['overtime_rate']},
          },
    ];
    if (lines.any(
      (line) => _lines!.any((one) => one['overtime'] is String && !readNumber(one['overtime'] as String).good),
    )) {
      setState(() => _problem = _t('form.number'));
      return;
    }
    setState(() {
      _busy = true;
      _problem = null;
    });
    final works = _site.works, record = _record;
    try {
      final body = {
        'data': {'date': _day},
        'lines': {'workers': lines},
      };
      final Record? saved;
      if (record == null) {
        saved = await works.create(newId(), {
          'kind': 'attendance',
          'project_id': _project,
          ...body,
        }, title: '${_t('attendance.title')}: ${_t.date(_day)}');
      } else {
        saved = await works.put(
          (client) => client.updateRecord(record.id, {...body, 'lock_version': record.lockVersion}),
        );
      }
      if (!mounted) {
        return;
      }
      say(context, _t(saved == null ? 'app.paper_waits' : 'common.saved'));
      setState(() {
        _changed = false;
        if (saved != null) {
          _record = saved;
        }
      });
      if (saved == null) {
        Navigator.pop(context);
      }
    } on ApiError catch (error) {
      if (mounted) {
        final fields = error.details['fields'];
        setState(
          () => _problem = fields is Json && fields.isNotEmpty
              ? '${(fields.values.first as List).first}'
              : error.text(_t.locale),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<bool> _mayLeave() async =>
      !_changed || await ask(context, title: _t('app.discard'), yes: _t('app.discard_yes'), no: _t('common.keep'));

  @override
  Widget build(BuildContext context) {
    final t = context.t, lines = _lines, store = Site.of(context).store;
    int count(String day) => lines?.where((line) => line['day'] == day).length ?? 0;
    return PopScope(
      canPop: !_changed && !_busy,
      onPopInvokedWithResult: (popped, _) async {
        if (!popped && !_busy && await _mayLeave() && context.mounted) {
          setState(() => _changed = false);
          Navigator.pop(context);
        }
      },
      child: Screen(
        title: t('attendance.title'),
        note: t('attendance.note'),
        bottom: lines == null || lines.isEmpty
            ? null
            : Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 8,
                children: [
                  Text(
                    [
                      t('attendance.count', {'full': count('full'), 'half': count('half'), 'absent': count('absent')}),
                      if (!_changed && _record?.amount != null) taka(t, _record!.amount!),
                    ].join(' · '),
                  ),
                  if (_problem != null) Notice(_problem!, tone: Tone.stop),
                  if (!_locked) Press(t('common.save'), look: Look.full, busy: _busy, onPressed: _busy ? null : _save),
                ],
              ),
        children: [
          if (store.projects().isEmpty)
            Empty(
              t('today.no_projects'),
              action: Press(t('nav.projects'), onPressed: () => go(context, const ProjectsScreen())),
            )
          else ...[
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                ProjectPick(
                  value: _project,
                  onChanged: (value) async {
                    if (value != _project && await _mayLeave()) {
                      _project = value;
                      await _load();
                    }
                  },
                ),
                Labelled(
                  t('field.date'),
                  DateField(
                    value: _day,
                    onChanged: (value) async {
                      if (value != null && value != _day && await _mayLeave()) {
                        _day = value;
                        await _load();
                      }
                    },
                  ),
                ),
                Wrap(
                  spacing: 10,
                  runSpacing: 10,
                  children: [
                    if (_mayWrite)
                      Press(
                        t('attendance.khoraki'),
                        icon: Icons.payments_outlined,
                        onPressed: () => add(context, RecordFormScreen('advance', project: _project)),
                      ),
                    if (_seesMoney)
                      Press(
                        t('attendance.wage_sheet'),
                        icon: Icons.request_quote_outlined,
                        onPressed: () => go(context, FigureScreen('wages', project: _project)),
                      ),
                  ],
                ),
                const SizedBox(height: 4),
              ],
            ),
            if (_later) Notice(t('app.attendance_offline'), tone: Tone.gap),
            if (_problem != null && lines == null)
              Notice(
                _problem!,
                tone: Tone.stop,
                actions: [Press(t('common.try_again'), onPressed: _load)],
              )
            else if (lines == null)
              Waiting(t('common.loading'))
            else if (lines.isEmpty)
              Empty(t('attendance.none'), text: t('attendance.none_note'), action: _locked ? null : _addWorker(t))
            else ...[
              if (_record != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Wrap(
                    spacing: 10,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Press(
                        t('attendance.see', {'number': _record!.number}),
                        look: Look.quiet,
                        onPressed: () => follow(context, '/records/${_record!.id}'),
                      ),
                      StepTag(_record!.status, _record!.statusLabel),
                    ],
                  ),
                ),
              Sheet(children: [for (final line in lines) _worker(context, line)]),
              if (!_locked) Padding(padding: const EdgeInsets.only(top: 14), child: _addWorker(t)),
            ],
          ],
        ],
      ),
    );
  }

  Widget _addWorker(Texts t) => Press(
    t('attendance.add_worker'),
    icon: Icons.person_add_alt,
    onPressed: () async {
      final saved = await go<Saved>(
        context,
        RecordFormScreen(
          'worker',
          project: _project,
          now: true,
          start: (data: {'active': true}, lines: const {}, refs: const {}),
        ),
      );
      final worker = saved?.record;
      if (worker != null && mounted) {
        // What was marked already stays marked.
        setState(() {
          _refs = {
            ..._refs,
            worker.id: {'title': worker.title, 'kind': 'worker'},
          };
          _lines = [
            ...?_lines,
            {'worker': worker.id, 'day': 'full', 'overtime': null, 'wage': worker.data['wage'], 'overtime_rate': null},
          ];
          _changed = true;
        });
      }
    },
  );

  Widget _worker(BuildContext context, Json line) {
    final t = context.t, tones = context.tones, day = line['day'] as String?;
    final name = (_refs[line['worker']] as Json?)?['title'] as String? ?? '—';
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          Text(name, style: context.styles.titleSmall),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              for (final (part, front, back) in [
                ('full', tones.onTeal, tones.teal),
                ('half', tones.gap, tones.gapWash),
                ('absent', tones.stop, tones.stopWash),
              ])
                Semantics(
                  label: '$name: ${t('attendance.$part')}',
                  inMutuallyExclusiveGroup: true,
                  checked: day == part,
                  excludeSemantics: true,
                  onTap: _locked ? null : () => _mark(line, 'day', part),
                  child: Material(
                    color: day == part ? back : tones.sheet,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(10),
                      side: BorderSide(color: day == part ? back : tones.edge),
                    ),
                    child: InkWell(
                      customBorder: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                      onTap: _locked ? null : () => _mark(line, 'day', part),
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(minHeight: 48, minWidth: 64),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 12),
                          child: Center(
                            widthFactor: 1,
                            heightFactor: 1,
                            child: Text(
                              t('attendance.$part'),
                              style: context.styles.labelLarge!.copyWith(color: day == part ? front : tones.ink),
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
          if (day == 'full' || day == 'half')
            Row(
              spacing: 10,
              children: [
                Expanded(child: Text(t('attendance.overtime'), style: context.styles.bodySmall)),
                SizedBox(
                  width: 96,
                  child: Semantics(
                    label: '$name: ${t('attendance.overtime')}',
                    child: TextFormField(
                      key: ValueKey('${line['worker']}/$_day/$_asked'),
                      enabled: !_locked,
                      initialValue: switch (line['overtime']) {
                        null => '',
                        final num hours => t.num_(rounded(hours)),
                        final other => '$other',
                      },
                      textAlign: TextAlign.end,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      onChanged: (value) => _mark(line, 'overtime', value),
                    ),
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }

  void _mark(Json line, String name, Object? value) => setState(() {
    line[name] = value;
    _changed = true;
  });
}
