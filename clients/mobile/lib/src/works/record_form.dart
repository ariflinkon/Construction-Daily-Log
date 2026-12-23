import '../base.dart';
import '../capture.dart';
import '../form.dart';
import '../today.dart';
import 'files.dart';
import 'known.dart';
import 'pieces.dart';

/// What a form begins with.
typedef Start = ({Json data, Json lines, Json refs});

/// What came of a form. No record means that it waits on the phone for a network.
class Saved {
  const Saved(this.record);

  final Record? record;
}

/// Kinds that can be added in the middle of another form.
const _quick = {'party', 'account', 'item', 'worker', 'phase', 'equipment'};

/// A new record of any kind, or a change of one. The server says which fields there are, so a new one needs no new
/// app. It closes with [Saved].
class RecordFormScreen extends StatelessWidget {
  const RecordFormScreen(
    this.kind, {
    this.record,
    this.project,
    this.start,
    this.from,
    this.template,
    this.language,
    this.paper,
    this.brief = false,
    this.now = false,
    super.key,
  });

  final String kind;

  /// The record to change. Without one a new record is made.
  final Record? record;
  final String? project;
  final Start? start;

  /// Out of another record: a payment out of a bill, for example.
  final String? from;
  final String? template;
  final String? language;

  /// One that the server refused, to correct it.
  final Paper? paper;

  /// Only what must be filled in, for adding a party or a material in the middle of another form.
  final bool brief;

  /// The page behind needs the answer of the server, so it cannot wait for a network.
  final bool now;

  @override
  Widget build(BuildContext context) => WithKinds(
    waiting: Screen(title: context.t('works.add_new'), children: [Waiting(context.t('common.loading'))]),
    builder: (context, kinds) => _Form(this, kinds[kind]!, kinds),
  );
}

class _Form extends StatefulWidget {
  const _Form(this.about, this.kind, this.kinds);

  final RecordFormScreen about;
  final Kind kind;
  final Map<String, Kind> kinds;

  @override
  State<_Form> createState() => _FormState();
}

class _FormState extends State<_Form> {
  late final Kind _kind = widget.kind;
  late final RecordFormScreen _about = widget.about;
  late final Site _site = Site.read(context);
  late final bool _seesMoney = _site.rights?.moneySee ?? false;
  late final List<KindField> _fields = [
    for (final field in _kind.fields)
      if (_open(field) && (!_about.brief || field.required)) field,
  ];

  String? _project;
  Json _data = {};
  final Map<String, List<Json>> _lines = {};
  final Json _refs = {};
  final Map<String, List<ChoicesItemsItem>> _lists = {};
  List<Option> _people = const [];
  final List<Attachment> _files = [];
  ReadPaper? _read;

  /// Goes up when the app filled something in, so that the boxes show it.
  int _round = 0;
  int _asked = 0;
  bool _ready = false, _changed = false, _busy = false;
  Map<String, String> _wrong = const {};
  String? _problem;

  Texts get _t => _site.texts;

  bool _open(KindField field) =>
      !field.computed &&
      !silentTypes.contains(field.type) &&
      (_seesMoney || _about.record == null || !isMoney(field.type));

  @override
  void initState() {
    super.initState();
    final record = _about.record, paper = _about.paper, projects = _site.store.projects();
    _project =
        record?.project?.id ??
        paper?.body['project_id'] as String? ??
        _about.project ??
        (_kind.scope == 'project' && projects.length == 1 ? projects.first.id : null);
    if (record != null) {
      _fill((data: record.data, lines: record.lines, refs: record.refs));
    } else if (paper != null) {
      _fill((data: paper.body['data'] as Json, lines: paper.body['lines'] as Json, refs: const {}));
    } else {
      _fill(_about.start ?? (data: const {}, lines: const {}, refs: const {}));
    }
    _ready = record != null || paper != null || _about.brief || _about.start != null;
    if (!_ready) {
      _prefill();
    }
    _lookUp();
  }

  // ---- what is filled in already

  Object? _shown(KindField field, Object? value) => value is num && isNumber(field.type)
      ? _t.amount(rounded(value, 6))
      : value ?? (field.type == 'check' ? false : null);

  void _fill(Start from) {
    _data = {
      // Hidden fields travel along: the place of a pin on a drawing, for example.
      for (final MapEntry(:key, :value) in from.data.entries) key: ?value,
      for (final field in _fields) field.name: _shown(field, from.data[field.name]),
    };
    for (final part in _kind.lines) {
      _lines[part.name] = [
        for (final line in (from.lines[part.name] as List?) ?? const <Json>[])
          {
            for (final field in part.fields)
              if (!field.computed) field.name: _shown(field, (line as Json)[field.name]),
            if ((line as Json)['id'] != null) 'id': line['id'],
          },
      ];
    }
    _refs.addAll(from.refs);
    _round++;
  }

  /// Everything the app knows already is filled in, and a person changes what is wrong.
  Future<void> _prefill() async {
    if (_kind.scope == 'project' && _project == null) {
      return;
    }
    final asked = ++_asked, works = _site.works;
    setState(() => _ready = false);
    final ask = works.prefill(
      _kind.name,
      project: _project,
      from: _about.from,
      template: _about.template,
      language: _about.language,
    );
    Json data = {}, lines = {}, refs = {};
    try {
      final answer = await works.fresh(ask);
      (data, lines, refs) = (answer.data, answer.lines, answer.refs);
    } on ApiError catch (error) {
      // What was filled in the last time still helps, but not its day.
      final kept = works.kept(ask)?.$1;
      if (kept != null) {
        (data, lines, refs) = ({...kept.data}, kept.lines, kept.refs);
      }
      if (_kind.date case final String date) {
        data[date] = dayOf(clock.now());
      }
      if (!error.passing && mounted) {
        _problem = error.text(_t.locale);
      }
    }
    if (mounted && asked == _asked) {
      setState(() {
        // What somebody wrote before choosing the project stays.
        final typed = {
          for (final MapEntry(:key, :value) in _data.entries)
            if (value is String && value.isNotEmpty && data[key] == null) key: value,
        };
        _fill((data: data, lines: lines, refs: refs));
        _data.addAll(typed);
        _ready = true;
      });
    }
  }

  /// The records this form may point to.
  Future<void> _lookUp() async {
    final works = _site.works, project = _project;
    final all = [..._kind.fields, for (final part in _kind.lines) ...part.fields];
    if (all.any((field) => field.type == 'person' && !field.computed)) {
      _show(works.people(), (team) {
        _people = [for (final one in team.members) (value: one.id, label: one.name, note: null)];
      }).ignore();
    }
    for (final kinds in {
      for (final field in all)
        if (field.kinds != null && _open(field)) field.kinds!.join(','),
    }) {
      if (!mounted || project != _project) {
        return;
      }
      await _show(works.choices(kinds.split(','), project), (answer) {
        if (project == _project) {
          _lists[kinds] = answer.items;
        }
      });
    }
  }

  Future<void> _show<T>(Ask<T> ask, void Function(T value) use) async {
    final works = _site.works;
    if (works.kept(ask) case (final value, _)?) {
      setState(() => use(value));
    }
    try {
      final value = await works.fresh(ask);
      if (mounted) {
        setState(() => use(value));
      }
    } on ApiError {
      // The list of the last time stays.
    }
  }

  // ---- sending

  Object? _value(KindField field, Object? raw, String at, Map<String, String> wrong) {
    Object? out = raw is String ? raw.trim() : raw;
    if (isNumber(field.type) && out is String) {
      final minus = RegExp('^[-−]').hasMatch(out);
      final number = readNumber(minus ? out.substring(1) : out);
      if (!number.good) {
        wrong[at] = _t('form.number');
      }
      out = number.value == null || !minus ? number.value : -number.value!;
    } else if (field.type == 'unit' && out is String) {
      final typed = out;
      out = workUnits.where((unit) => unit == typed || _t.label('units', unit) == typed).firstOrNull ?? typed;
    }
    if (isEmptyValue(out)) {
      out = null;
      if (field.required) {
        wrong[at] ??= _t('form.required');
      }
    }
    return out;
  }

  Future<void> _send() async {
    final wrong = <String, String>{};
    final data = <String, dynamic>{
      for (final field in _kind.fields)
        if (silentTypes.contains(field.type) && !field.computed && _data.containsKey(field.name))
          field.name: _data[field.name],
      for (final field in _fields) field.name: _value(field, _data[field.name], 'data.${field.name}', wrong),
    };
    final lines = {
      for (final part in _kind.lines)
        part.name: [
          for (final (n, line) in _lines[part.name]!.indexed)
            {
              for (final field in part.fields)
                if (!field.computed && (_seesMoney || _about.record == null || !isMoney(field.type)))
                  field.name: _value(field, line[field.name], 'lines.${part.name}.$n.${field.name}', wrong),
              'id': ?line['id'],
            },
        ],
    };
    if (_kind.scope == 'project' && _project == null) {
      wrong['project_id'] = _t('form.required');
    }
    setState(() {
      _wrong = wrong;
      _problem = wrong.isEmpty ? null : _t('works.look_above');
    });
    if (wrong.isNotEmpty) {
      return;
    }
    setState(() => _busy = true);
    final works = _site.works, record = _about.record;
    final body = {'kind': _kind.name, 'project_id': _project, 'data': data, 'lines': lines};
    try {
      final Record? saved;
      if (record != null) {
        saved = await works.put(
          (client) =>
              client.updateRecord(record.id, {'data': data, 'lines': lines, 'lock_version': record.lockVersion}),
        );
      } else if (_about.brief || _about.now) {
        saved = await works.put((client) => client.createRecord(body, key: _key));
      } else {
        saved = await works.create(newId(), body, title: _title(), files: _files);
        if (_about.paper != null) {
          _site.store.dropPaper(_about.paper!.id);
        }
      }
      if (mounted) {
        _leave(Saved(saved));
      }
    } on ApiError catch (error) {
      if (mounted) {
        final fields = error.details['fields'];
        setState(() {
          _wrong = {
            if (fields is Json)
              for (final MapEntry(:key, :value) in fields.entries) key: '${(value as List).first}',
          };
          final loose = [
            for (final MapEntry(:key, :value) in _wrong.entries)
              if (!_known(key)) value,
          ];
          _problem = _wrong.isEmpty
              ? error.text(_t.locale)
              : [...loose, if (loose.length < _wrong.length) _t('works.look_above')].join('\n');
        });
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  final String _key = newId();

  bool _known(String at) =>
      at == 'project_id' ||
      _fields.any((field) => at == 'data.${field.name}') ||
      _kind.lines.any((part) => at.startsWith('lines.${part.name}'));

  /// How the paper is called while it waits on the phone.
  String _title() {
    final words = [
      for (final field in _fields)
        if (const {'text', 'area', 'ref'}.contains(field.type))
          field.type == 'ref' ? _nameOf(field, _data[field.name]) : _data[field.name] as String?,
    ].nonNulls.where((one) => one.trim().isNotEmpty).firstOrNull;
    return [_kind.label, if (words != null) words.length > 60 ? '${words.substring(0, 60)}…' : words].join(': ');
  }

  void _leave(Saved? saved) {
    setState(() => _changed = false);
    Navigator.pop(context, saved);
  }

  // ---- the page

  void _set(Json where, String name, Object? value, String at) => setState(() {
    where[name] = value;
    _changed = true;
    // What was wrong with a field is over once somebody changes it.
    if (_wrong.keys.any((key) => key.startsWith(at))) {
      _wrong = {
        for (final MapEntry(:key, :value) in _wrong.entries)
          if (!key.startsWith(at)) key: value,
      };
    }
  });

  @override
  Widget build(BuildContext context) {
    final t = context.t, record = _about.record;
    final reads =
        record == null &&
        !_about.brief &&
        const {'expense', 'grn'}.contains(_kind.name) &&
        _site.hears &&
        _site.works.has('papers_ai');
    return PopScope(
      canPop: !_changed && !_busy,
      onPopInvokedWithResult: (popped, _) async {
        if (!popped &&
            !_busy &&
            await ask(context, title: t('app.discard'), yes: t('app.discard_yes'), no: t('common.keep')) &&
            mounted) {
          _leave(null);
        }
      },
      child: Screen(
        title: record == null ? '${t('works.add_new')}: ${_kind.label}' : record.title,
        note: record == null && !_about.brief ? _kind.note : null,
        bottom: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_problem != null) Notice(_problem!, tone: Tone.stop),
            Press(
              t('common.save'),
              look: Look.full,
              busy: _busy,
              onPressed: _busy || !_ready && !_waitsForProject ? null : _send,
            ),
          ],
        ),
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 18,
            children: [
              if (_about.paper?.error case final ApiError error) Notice(error.text(t.locale), tone: Tone.stop),
              if (reads) _reader(t),
              if (_read case final ReadPaper read) _found(t, read),
              if (_kind.scope != 'company' && record == null && !_about.brief)
                Labelled(
                  '${t('field.project')}${_kind.scope == 'either' ? ' (${t('common.optional')})' : ''}',
                  Pick(
                    value: _site.store.projects().any((one) => one.id == _project) ? _project : null,
                    none: _kind.scope == 'either' ? t('works.whole_company') : null,
                    options: projectChoices(t, _site.store),
                    decoration: InputDecoration(errorText: _wrong['project_id']),
                    onChanged: (value) {
                      setState(() {
                        _project = value;
                        _changed = true;
                        _wrong = {..._wrong}..remove('project_id');
                      });
                      if (_about.start == null && _about.paper == null) {
                        _prefill();
                      }
                      _lookUp();
                    },
                  ),
                ),
              if (!_ready && !_waitsForProject)
                Waiting(t('common.loading'))
              else ...[
                for (final field in _fields) _input(context, field, _data, 'data.${field.name}'),
                if (!_about.brief)
                  for (final part in _kind.lines) _part(context, part),
                if (record == null && _kind.files && !_about.brief && !_about.now) _papers(t),
              ],
            ],
          ),
        ],
      ),
    );
  }

  bool get _waitsForProject => _kind.scope == 'project' && _project == null;

  // ---- one field

  String? _nameOf(KindField field, Object? id) => id == null
      ? null
      : (field.type == 'person'
                ? _people.where((one) => one.value == id).firstOrNull?.label
                : _lists[field.kinds?.join(',')]?.where((one) => one.id == id).firstOrNull?.title) ??
            (_refs[id] as Json?)?['title'] as String?;

  /// A report that people make themselves is about the fields of another kind.
  List<(String, String)>? _words(KindField field) {
    if (_kind.name != 'saved_report') {
      return null;
    }
    final source = widget.kinds[_data['source']];
    return switch (field.name) {
      'source' => [for (final one in widget.kinds.values) (one.name, one.many)],
      'status' => source == null ? null : [for (final one in source.statuses) (one.value, one.label)],
      'columns' || 'group' => [
        ('number', _t('works.number')),
        ('project', _t('field.project')),
        ('status', _t('field.status')),
        for (final one in source?.fields ?? const <KindField>[])
          if (!silentTypes.contains(one.type)) (one.name, one.label),
      ],
      _ => null,
    };
  }

  Widget _input(BuildContext context, KindField field, Json where, String at, {bool line = false}) {
    final t = context.t, value = where[field.name], wrong = _wrong[at];
    final look = InputDecoration(
      helperText: line ? null : field.hint,
      helperMaxLines: 6,
      errorText: wrong,
      errorMaxLines: 4,
    );
    final label = [
      field.label,
      if (field.type == 'percent') ' %',
      if (!field.required && !line) ' (${t('common.optional')})',
    ].join();
    void set(Object? to) => _set(where, field.name, to, at);
    final words = _words(field);
    switch (field.type) {
      case 'check':
        return CheckboxListTile(
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
          title: Text(field.label, style: context.styles.bodyLarge),
          subtitle: field.hint == null || line ? null : Text(field.hint!),
          value: value == true,
          onChanged: set,
        );
      case 'date' || 'month':
        return Labelled(
          label,
          DateField(
            value: value == null
                ? null
                : field.type == 'month'
                ? '$value-01'
                : value as String,
            clear: !field.required,
            wrong: wrong,
            month: field.type == 'month',
            onChanged: (to) => set(field.type == 'month' ? to?.substring(0, 7) : to),
          ),
        );
      case 'pick':
        return Labelled(
          label,
          Pick(
            value: value as String?,
            none: field.required ? null : t('works.none'),
            options: [for (final one in field.options ?? const <KindFieldOptionsItem>[]) (one.value, one.label)],
            decoration: look,
            onChanged: set,
          ),
        );
      case 'project':
        return Labelled(
          label,
          Pick(
            value: value as String?,
            none: field.required ? null : t('works.none'),
            options: projectChoices(t, _site.store),
            decoration: look,
            onChanged: set,
          ),
        );
      case 'person' || 'ref':
        return Labelled(
          label,
          ChooseBox(
            shown: value == null ? null : _nameOf(field, value) ?? '—',
            look: look,
            onTap: () => _choose(field, where, at, line: line),
          ),
        );
      case 'refs' || 'words':
        final chosen = {...((value as List?) ?? const []).cast<String>()};
        final options = field.type == 'words'
            ? [for (final (id, name) in words ?? const <(String, String)>[]) (value: id, label: name, note: null)]
            : _options(field);
        return Labelled(
          label,
          ChooseBox(
            shown: chosen.isEmpty
                ? null
                : [
                    for (final id in chosen)
                      options.where((one) => one.value == id).firstOrNull?.label ?? _nameOf(field, id) ?? '—',
                  ].join(', '),
            look: look,
            onTap: () async {
              final answer = await choose(context, title: field.label, options: options, many: chosen);
              if (answer != null) {
                set([...answer.many]);
              }
            },
          ),
        );
    }
    if (words != null && field.type == 'text') {
      return Labelled(
        label,
        ChooseBox(
          shown: value == null ? null : words.where((one) => one.$1 == value).firstOrNull?.$2 ?? '$value',
          look: look,
          onTap: () async {
            final answer = await choose(
              context,
              title: field.label,
              none: field.required ? null : t('works.none'),
              options: [for (final (id, name) in words) (value: id, label: name, note: null)],
            );
            if (answer != null) {
              set(answer.one?.value);
            }
          },
        ),
      );
    }
    final number = isNumber(field.type), area = field.type == 'area';
    final box = TextFormField(
      key: ValueKey('$at/$_round/${where['']}'),
      initialValue: value == null
          ? null
          : field.type == 'unit'
          ? t.label('units', '$value')
          : '$value',
      decoration: look.copyWith(prefixText: isMoney(field.type) ? '৳ ' : null),
      keyboardType: number
          ? TextInputType.numberWithOptions(decimal: true, signed: field.type.startsWith('signed'))
          : area
          ? TextInputType.multiline
          : null,
      textCapitalization: TextCapitalization.sentences,
      minLines: area ? (field.name == 'body' ? 12 : 3) : 1,
      maxLines: area ? (field.name == 'body' ? 24 : 8) : 1,
      onChanged: set,
    );
    return Labelled(
      label,
      field.type != 'unit'
          ? box
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                box,
                if (isEmptyValue(value))
                  Wrap(
                    spacing: 6,
                    children: [
                      for (final unit in const ['bag', 'cft', 'sft', 'kg', 'ton', 'pcs', 'rft'])
                        ActionChip(
                          label: Text(t.label('units', unit)),
                          materialTapTargetSize: MaterialTapTargetSize.padded,
                          onPressed: () {
                            set(unit);
                            setState(() => _round++);
                          },
                        ),
                    ],
                  ),
              ],
            ),
    );
  }

  List<Option> _options(KindField field) => [
    for (final one in _lists[field.kinds?.join(',')] ?? const <ChoicesItemsItem>[])
      (value: one.id, label: one.title, note: _t.num_(one.number)),
  ];

  Future<void> _choose(KindField field, Json where, String at, {required bool line}) async {
    final kinds = [
      for (final name in field.kinds ?? const <String>[])
        if (_quick.contains(name) && widget.kinds[name] != null && _site.adds(widget.kinds[name]!)) widget.kinds[name]!,
    ];
    final answer = await choose(
      context,
      title: field.label,
      none: field.required ? null : _t('works.none'),
      options: field.type == 'person' ? _people : _options(field),
      onAdd: _about.brief || kinds.isEmpty ? null : () => _add(field, kinds),
    );
    if (answer == null || !mounted) {
      return;
    }
    final id = answer.one?.value;
    _set(where, field.name, id, at);
    final chosen = _lists[field.kinds?.join(',')]?.where((one) => one.id == id).firstOrNull;
    if (line && chosen != null) {
      setState(() => _take(where, chosen));
    }
  }

  /// The price from the list is a start. A person may write another one.
  void _take(Json line, ChoicesItemsItem chosen) {
    final price = chosen.kind == 'worker' ? 'wage' : 'rate';
    if (chosen.rate != null && line.containsKey(price) && isEmptyValue(line[price])) {
      line[price] = _t.amount(rounded(chosen.rate!));
    }
    if (chosen.kind == 'boq') {
      line['about'] = isEmptyValue(line['about']) ? chosen.title : line['about'];
    }
    if (line.containsKey('unit') && isEmptyValue(line['unit']) && chosen.unit != null) {
      line['unit'] = chosen.unit;
    }
    _round++;
  }

  Future<Option?> _add(KindField field, List<Kind> kinds) async {
    var kind = kinds.first;
    if (kinds.length > 1) {
      final which = await choose(
        context,
        title: _t('works.add_new'),
        options: [for (final one in kinds) (value: one.name, label: one.label, note: null)],
      );
      if (which?.one == null || !mounted) {
        return null;
      }
      kind = widget.kinds[which!.one!.value]!;
    }
    final saved = await go<Saved>(
      context,
      RecordFormScreen(kind.name, brief: true, project: kind.scope == 'project' ? _project : null),
    );
    final made = saved?.record;
    if (made == null || !mounted) {
      return null;
    }
    setState(() {
      _refs[made.id] = {'title': made.title, 'kind': made.kind};
      final list = field.kinds!.join(',');
      _lists[list] = [
        ..._lists[list] ?? const [],
        ChoicesItemsItem({
          'id': made.id,
          'kind': made.kind,
          'title': made.title,
          'number': made.number,
          'unit': made.data['unit'],
          'rate': made.data['rate'] ?? made.data['wage'],
          'type': made.data['type'],
          'status': made.status,
        }),
      ];
    });
    return (value: made.id, label: made.title, note: null);
  }

  // ---- lines

  Widget _part(BuildContext context, KindLinesItem part) {
    final t = context.t, lines = _lines[part.name]!, at = 'lines.${part.name}';
    final fields = [
      for (final field in part.fields)
        if (_open(field)) field,
    ];
    final counts =
        part.fields.any((field) => field.name == 'amount' && field.computed) &&
        fields.any((field) => field.name == 'rate');
    final sums = [for (final line in lines) lineSum(line['qty'], line['rate'])];
    return Section(
      title: part.label,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          for (final (n, line) in lines.indexed)
            Sheet(
              padding: const EdgeInsets.fromLTRB(14, 6, 14, 14),
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: [
                    Row(
                      children: [
                        Expanded(child: Text(t.num_(n + 1), style: context.styles.titleSmall)),
                        IconButton(
                          icon: const Icon(Icons.delete_outline),
                          color: context.tones.stop,
                          tooltip: t('works.remove_line', {'n': n + 1}),
                          onPressed: () => setState(() {
                            lines.removeAt(n);
                            _changed = true;
                            _wrong = const {};
                            _round++;
                          }),
                        ),
                      ],
                    ),
                    _Pairs([
                      for (final field in fields)
                        (
                          small: isNumber(field.type) || const {'unit', 'check'}.contains(field.type),
                          child: _input(context, field, line, '$at.$n.${field.name}', line: true),
                        ),
                    ]),
                    if (counts && sums[n] != null)
                      Text(
                        '${t('works.amount')}: ${taka(t, sums[n]!)}',
                        textAlign: TextAlign.end,
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                    if (_wrong['$at.$n'] case final String wrong)
                      Text(wrong, style: TextStyle(color: context.tones.stop)),
                  ],
                ),
              ],
            ),
          if (_wrong[at] case final String wrong) Text(wrong, style: TextStyle(color: context.tones.stop)),
          Press(
            '${t('works.add_line')} (${part.label})',
            icon: Icons.add,
            onPressed: () => setState(() {
              _changed = true;
              lines.add({
                for (final field in part.fields)
                  if (!field.computed)
                    field.name: field.type == 'check'
                        ? false
                        : field.name == 'day'
                        ? 'full'
                        : null,
              });
            }),
          ),
          if (counts && lines.length > 1)
            Text(
              '${t('works.lines_total', {'n': lines.length})} ${taka(t, sums.nonNulls.fold<num>(0, (all, one) => all + one))}',
              textAlign: TextAlign.end,
              style: context.styles.titleSmall,
            ),
        ],
      ),
    );
  }

  // ---- files, and a receipt that the AI reads

  Widget _papers(Texts t) => Section(
    title: t('works.files'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        if (_files.isNotEmpty)
          Sheet(
            children: [
              for (final (n, file) in _files.indexed)
                ListTile(
                  leading: Icon(file.name.endsWith('.pdf') ? Icons.picture_as_pdf_outlined : Icons.image_outlined),
                  title: Text(file.name),
                  subtitle: Text(t.bytes(file.bytes.length)),
                  trailing: IconButton(
                    icon: const Icon(Icons.close),
                    tooltip: t('common.delete'),
                    onPressed: () => setState(() => _files.removeAt(n)),
                  ),
                ),
            ],
          ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Press(
            t('works.add_file'),
            icon: Icons.attach_file,
            onPressed: () async {
              final files = await gather(context);
              if (mounted && files.isNotEmpty) {
                setState(() {
                  _files.addAll(files);
                  _changed = true;
                });
              }
            },
          ),
        ),
      ],
    ),
  );

  Widget _reader(Texts t) => Sheet(
    padding: const EdgeInsets.all(16),
    children: [
      Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 8,
        children: [
          Doing(
            label: t(_kind.name == 'grn' ? 'paper.challan' : 'paper.receipt'),
            icon: Icons.photo_camera_outlined,
            work: () async {
              if (!(_site.me?.user.aiConsent ?? false)) {
                if (!await askConsent(context)) {
                  return;
                }
                _site.work.agree(free: _site.me!.access.aiFree);
                await _site.engine.run();
              }
              final photo = (await pictures(await _site.phone.takePhoto())).firstOrNull;
              if (photo == null) {
                return;
              }
              final read = await _site.client.readPaper(photo, kind: _kind.name);
              if (mounted) {
                setState(() {
                  _fill((
                    data: {..._data, for (final MapEntry(:key, :value) in read.data.entries) key: ?value},
                    lines: {
                      for (final part in _kind.lines)
                        part.name: isEmptyValue(read.lines[part.name]) ? _lines[part.name] : read.lines[part.name],
                    },
                    refs: read.refs,
                  ));
                  // The photo of the receipt belongs to the voucher.
                  _files.add(photo);
                  _read = read;
                  _changed = true;
                });
              }
            },
          ),
          Text(t('paper.note'), style: context.styles.bodySmall),
        ],
      ),
    ],
  );

  Widget _found(Texts t, ReadPaper read) {
    final strange = [
      for (final one in read.seen.items)
        if (!one.known) one.name,
    ];
    return Notice(
      [
        t(read.check.isEmpty ? 'paper.read' : 'paper.check'),
        for (final one in read.check) t.label('paper.check', one),
        if (strange.isNotEmpty && _kind.name == 'grn') t('paper.unknown', {'names': strange.join(', ')}),
      ].join(' '),
      tone: read.check.isEmpty ? Tone.good : Tone.gap,
    );
  }
}

/// Two small boxes beside each other where there is room for them.
class _Pairs extends StatelessWidget {
  const _Pairs(this.boxes);

  final List<({bool small, Widget child})> boxes;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    final beside = MediaQuery.textScalerOf(context).scale(10) < 13 && MediaQuery.sizeOf(context).width >= 340;
    for (var n = 0; n < boxes.length; n++) {
      if (beside && boxes[n].small && n + 1 < boxes.length && boxes[n + 1].small) {
        rows.add(
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 12,
            children: [
              Expanded(child: boxes[n].child),
              Expanded(child: boxes[n + 1].child),
            ],
          ),
        );
        n++;
      } else {
        rows.add(boxes[n].child);
      }
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 12, children: rows);
  }
}
