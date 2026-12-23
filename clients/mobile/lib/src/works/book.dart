import 'dart:async';

import '../base.dart';
import '../form.dart';
import 'attendance.dart';
import 'boq.dart';
import 'calculator.dart';
import 'drawing.dart';
import 'known.dart';
import 'links.dart';
import 'pieces.dart';
import 'record.dart';
import 'record_form.dart';

/// The list of one kind of record: bills, purchases, tests, letters and so on.
class BookScreen extends StatefulWidget {
  const BookScreen(this.kind, {this.project, this.status, this.party, this.ref, super.key});

  final String kind;
  final String? project;
  final String? status;
  final String? party;
  final String? ref;

  @override
  State<BookScreen> createState() => _BookScreenState();
}

class _BookScreenState extends State<BookScreen> {
  late String? _project = widget.project, _status = widget.status;
  String? _from, _to, _words;
  Timer? _typing;

  @override
  void dispose() {
    _typing?.cancel();
    super.dispose();
  }

  Filter get _which => Filter(
    widget.kind,
    project: _project,
    status: _status,
    from: _from,
    to: _to,
    words: _words,
    party: widget.party,
    ref: widget.ref,
  );

  Future<void> _add(Kind kind) => switch (kind.name) {
    'attendance' => go<void>(context, AttendanceScreen(project: _project)),
    'letter' => go<void>(context, LetterScreen(project: _project)),
    _ => add(context, RecordFormScreen(kind.name, project: _project)),
  };

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    return WithKinds(
      waiting: Screen(title: '', children: [Waiting(t('common.loading'))]),
      builder: (context, kinds) {
        final kind = kinds[widget.kind];
        if (kind == null) {
          return Screen(title: t('app.log_gone'), children: [Notice(t('works.no_right'))]);
        }
        final open = site.works.has(kind.name), mayAdd = site.adds(kind);
        final which = _which;
        return Screen(
          title: kind.many,
          note: kind.note,
          onRefresh: () => refresh(site),
          actions: [
            if (site.works.has('excel'))
              Builder(
                builder: (context) => IconButton(
                  icon: const Icon(Icons.table_view_outlined),
                  tooltip: 'Excel',
                  onPressed: () => _excel(context, which),
                ),
              ),
          ],
          bottom: mayAdd
              ? Press(t('works.add_new'), look: Look.full, icon: Icons.add, onPressed: () => _add(kind))
              : null,
          children: [
            if (!open) const NotInPlan(),
            if (kind.name == 'boq' && mayAdd)
              _beside(t('boq.title'), Icons.upload_file, () => go(context, BoqScreen(project: _project))),
            if (kind.name == 'rebar')
              _beside(t('calculator.title'), Icons.calculate_outlined, () => go(context, const CalculatorScreen())),
            _filters(context, kind),
            Known(
              ask: (works) => works.records(which),
              builder: (context, page) =>
                  _Items(key: ValueKey('$which'), kind: kind, which: which, page: page, first: mayAdd),
            ),
          ],
        );
      },
    );
  }

  Widget _beside(String name, IconData icon, VoidCallback onPressed) => Padding(
    padding: const EdgeInsets.only(bottom: 14),
    child: Align(
      alignment: AlignmentDirectional.centerStart,
      child: Press(name, icon: icon, onPressed: onPressed),
    ),
  );

  Future<void> _excel(BuildContext context, Filter which) async {
    final site = Site.read(context);
    say(context, site.texts('common.loading'));
    try {
      await hand(
        context,
        '${which.kind}-${dayOf(clock.now())}.xlsx',
        () => site.client.recordsFile(
          kind: which.kind,
          projectId: which.project,
          status: which.status,
          from: which.from,
          to: which.to,
          q: which.words,
          partyId: which.party,
          refId: which.ref,
        ),
      );
    } on ApiError catch (error) {
      if (context.mounted) {
        say(context, error.text(site.texts.locale));
      }
    }
  }

  Widget _filters(BuildContext context, Kind kind) {
    final t = context.t;
    final count = [_status, _from, _to].nonNulls.length;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          TextField(
            decoration: InputDecoration(prefixIcon: const Icon(Icons.search), labelText: t('works.search')),
            onChanged: (words) {
              _typing?.cancel();
              _typing = Timer(const Duration(milliseconds: 400), () {
                final now = words.trim();
                setState(() => _words = now.isEmpty ? null : now);
              });
            },
          ),
          if (kind.scope != 'company')
            ProjectPick(
              value: _project,
              all: t('works.all_projects'),
              onChanged: (value) => setState(() => _project = value),
            ),
          if (kind.statuses.length > 1 || kind.date != null)
            Fold(
              title: count == 0 ? t('app.filters') : '${t('app.filters')} (${t.num_(count)})',
              child: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  if (kind.statuses.length > 1)
                    Labelled(
                      t('field.status'),
                      Pick(
                        value: _status,
                        none: t('works.all'),
                        options: [for (final one in kind.statuses) (one.value, one.label)],
                        onChanged: (value) => setState(() => _status = value),
                      ),
                    ),
                  if (kind.date != null) ...[
                    Labelled(
                      t('field.from'),
                      DateField(value: _from, clear: true, onChanged: (value) => setState(() => _from = value)),
                    ),
                    Labelled(
                      t('field.to'),
                      DateField(value: _to, clear: true, onChanged: (value) => setState(() => _to = value)),
                    ),
                  ],
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// What is asked again when somebody pulls the page down.
Future<void> refresh(Site site) async {
  site.store.round.value++;
  await site.engine.run();
}

class _Items extends StatefulWidget {
  const _Items({required this.kind, required this.which, required this.page, required this.first, super.key});

  final Kind kind;
  final Filter which;
  final Records page;
  final bool first;

  @override
  State<_Items> createState() => _ItemsState();
}

class _ItemsState extends State<_Items> {
  final List<RecordLine> _more = [];
  String? _next;

  @override
  void initState() {
    super.initState();
    _next = widget.page.nextCursor;
  }

  @override
  void didUpdateWidget(_Items old) {
    super.didUpdateWidget(old);
    if (old.page.json != widget.page.json) {
      _more.clear();
      _next = widget.page.nextCursor;
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, kind = widget.kind, items = [...widget.page.items, ..._more];
    if (items.isEmpty) {
      return Empty(
        t(widget.which.any ? 'works.nothing_found' : 'works.nothing_yet'),
        text: widget.first && !widget.which.any ? t('app.first_note') : null,
      );
    }
    final types = kind.statuses.length > 1
        ? null
        : kind.fields.where((field) => field.name == 'type').firstOrNull?.options;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        RecordList([
          for (final one in items) (one, types?.where((type) => type.value == one.data['type']).firstOrNull?.label),
        ], steps: kind.statuses.length > 1),
        if (_next != null)
          Doing(
            label: t('works.more'),
            work: () async {
              final page = await widget.which.load(Site.read(context).client, _next);
              if (mounted) {
                setState(() {
                  _more.addAll(page.items);
                  _next = page.nextCursor;
                });
              }
            },
          ),
      ],
    );
  }
}

class RecordList extends StatelessWidget {
  const RecordList(this.items, {this.steps = true, super.key});

  /// Each with something to say beside its number.
  final List<(RecordLine, String?)> items;
  final bool steps;

  @override
  Widget build(BuildContext context) => Sheet(
    children: [
      for (final (one, extra) in items)
        RecordRow(
          one,
          steps: steps,
          extra: extra,
          onTap: () => go(context, one.kind == 'drawing' ? DrawingScreen(one.id) : RecordScreen(one.id)),
        ),
    ],
  );
}

/// A letter begins with its kind and language, and then the text is written out.
class LetterScreen extends StatelessWidget {
  const LetterScreen({this.project, super.key});

  final String? project;

  @override
  Widget build(BuildContext context) {
    final t = context.t, store = Site.of(context).store;
    return WithKinds(
      waiting: Screen(title: '', children: [Waiting(t('common.loading'))]),
      builder: (context, kinds) {
        final kind = kinds['letter']!;
        final templates = kind.fields.where((field) => field.name == 'template').firstOrNull?.options ?? const [];
        return FormPage(
          title: kind.label,
          send: t('letter.write'),
          values: {'project_id': project, 'template': templates.firstOrNull?.value, 'language': t.locale},
          fields: [
            Field(
              'project_id',
              t('field.project'),
              kind: Input.choice,
              optional: true,
              options: [
                for (final one in store.projects()) (one.id, '${t.project(one.nameBn, one.nameEn)} (${one.code})'),
              ],
            ),
            Field(
              'template',
              t('letter.kind'),
              kind: Input.choice,
              options: [for (final one in templates) (one.value, one.label)],
            ),
            Field(
              'language',
              t('letter.language'),
              kind: Input.choice,
              options: const [('bn', 'বাংলা'), ('en', 'English')],
            ),
          ],
          onSend: (values) async {
            final navigator = Navigator.of(context);
            WidgetsBinding.instance.addPostFrameCallback((_) {
              if (navigator.mounted) {
                add(
                  navigator.context,
                  RecordFormScreen(
                    'letter',
                    project: values['project_id'] as String?,
                    template: values['template'] as String?,
                    language: values['language'] as String?,
                  ),
                ).ignore();
              }
            });
          },
        );
      },
    );
  }
}
