import 'dart:io';

import '../base.dart';
import '../form.dart';
import '../today.dart';

const _tones = {
  'approved': Tone.good,
  'paid': Tone.good,
  'cleared': Tone.good,
  'certified': Tone.good,
  'reached': Tone.good,
  'closed': Tone.good,
  'fixed': Tone.good,
  'answered': Tone.good,
  'won': Tone.good,
  'granted': Tone.good,
  'chosen': Tone.good,
  'handed_over': Tone.good,
  'applied': Tone.good,
  'submitted': Tone.gap,
  'waiting': Tone.gap,
  'sent': Tone.gap,
  'doing': Tone.gap,
  'rejected': Tone.stop,
  'bounced': Tone.stop,
  'refused': Tone.stop,
  'lost': Tone.stop,
};

class StepTag extends StatelessWidget {
  const StepTag(this.status, this.label, {super.key});

  final String status;
  final String label;

  @override
  Widget build(BuildContext context) => Tag(label, tone: _tones[status] ?? Tone.plain);
}

/// What the package does not have. The app never says what it costs or where to get it.
class NotInPlan extends StatelessWidget {
  const NotInPlan({super.key});

  @override
  Widget build(BuildContext context) => Notice(context.t('works.not_in_plan'));
}

/// One of the projects, or all of them.
class ProjectPick extends StatelessWidget {
  const ProjectPick({required this.value, required this.onChanged, this.all, super.key});

  final String? value;
  final ValueChanged<String?> onChanged;

  /// The words for no choice. Without them one project must be chosen.
  final String? all;

  @override
  Widget build(BuildContext context) {
    final t = context.t, options = projectChoices(t, Site.of(context).store);
    return Labelled(
      t('field.project'),
      Pick(
        value: options.any((one) => one.$1 == value) ? value : null,
        none: all,
        options: options,
        onChanged: onChanged,
      ),
    );
  }
}

/// One record in a list.
class RecordRow extends StatelessWidget {
  const RecordRow(this.record, {required this.onTap, this.steps = true, this.extra, super.key});

  final RecordLine record;
  final VoidCallback onTap;
  final bool steps;
  final String? extra;

  @override
  Widget build(BuildContext context) {
    final t = context.t, amount = record.amount;
    return InkWell(
      onTap: onTap,
      child: Semantics(
        button: true,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 56),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisAlignment: MainAxisAlignment.center,
              spacing: 2,
              children: [
                Text(record.title, style: context.styles.titleSmall),
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 10,
                  runSpacing: 4,
                  children: [
                    Text(
                      [
                        t.num_(record.number),
                        ?record.project?.code,
                        if (record.date != null) t.day(record.date!),
                        ?extra,
                      ].join(' · '),
                      style: context.styles.bodySmall,
                    ),
                    Wrap(
                      spacing: 10,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        if (amount != null) Text(taka(t, amount), style: const TextStyle(fontWeight: FontWeight.w600)),
                        if (steps) StepTag(record.status, record.statusLabel),
                      ],
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class TableHead {
  const TableHead(this.label, {this.number = false});

  final String label;
  final bool number;
}

/// A table that is pushed sideways when it is wider than the phone.
class WideTable extends StatefulWidget {
  const WideTable({required this.columns, required this.rows, this.total, super.key});

  final List<TableHead> columns;
  final List<List<Widget>> rows;
  final List<Widget>? total;

  @override
  State<WideTable> createState() => _WideTableState();
}

class _WideTableState extends State<WideTable> {
  static const _step = 60;
  int _shown = _step;

  @override
  Widget build(BuildContext context) {
    final tones = context.tones;
    Widget cell(Widget child, int column, {bool head = false}) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      child: Align(
        alignment: widget.columns[column].number ? AlignmentDirectional.topEnd : AlignmentDirectional.topStart,
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: head ? 170 : 230),
          child: DefaultTextStyle.merge(
            style: head ? context.styles.labelMedium : context.styles.bodyMedium!.copyWith(fontSize: 15),
            textAlign: widget.columns[column].number ? TextAlign.end : TextAlign.start,
            child: child,
          ),
        ),
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Material(
          color: tones.sheet,
          clipBehavior: Clip.antiAlias,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
            side: BorderSide(color: tones.line),
          ),
          child: LayoutBuilder(
            builder: (context, box) => SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: ConstrainedBox(
                constraints: BoxConstraints(minWidth: box.maxWidth),
                child: Table(
                  defaultColumnWidth: const IntrinsicColumnWidth(flex: 1),
                  defaultVerticalAlignment: TableCellVerticalAlignment.middle,
                  border: TableBorder(horizontalInside: BorderSide(color: tones.line)),
                  children: [
                    TableRow(
                      decoration: BoxDecoration(color: tones.sunk),
                      children: [
                        for (final (n, column) in widget.columns.indexed) cell(Text(column.label), n, head: true),
                      ],
                    ),
                    for (final row in widget.rows.take(_shown))
                      TableRow(children: [for (final (n, one) in row.indexed) cell(one, n)]),
                    if (widget.total != null)
                      TableRow(
                        decoration: BoxDecoration(color: tones.sunk),
                        children: [
                          for (final (n, one) in widget.total!.indexed)
                            cell(
                              DefaultTextStyle.merge(
                                style: const TextStyle(fontWeight: FontWeight.w600),
                                child: one,
                              ),
                              n,
                            ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
        if (widget.rows.length > _shown)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Press(context.t('works.more'), onPressed: () => setState(() => _shown += _step)),
          ),
      ],
    );
  }
}

/// Files that were fetched once stay on the phone.
Future<File> keptFile(Site site, String name, Future<List<int>> Function() load) async {
  final file = site.store.file('kept/$name');
  if (!file.existsSync()) {
    // Written beside it first, so half a file is never taken for a whole one.
    final part = await File('${file.path}.${newId()}').writeAsBytes(await load());
    await part.rename(file.path);
  }
  return file;
}

/// Fetches a file and hands it to the person: a printed paper is shown, a table goes to another app.
Future<void> hand(BuildContext context, String name, Future<List<int>> Function() load) async {
  final site = Site.read(context), from = placeOf(context);
  final file = site.store.file('kept/$name');
  await file.writeAsBytes(await load());
  await site.phone.shareFile(file, name, from);
}

/// A part of a page that opens when somebody wants to know more.
class Fold extends StatefulWidget {
  const Fold({required this.title, required this.child, super.key});

  final String title;
  final Widget Function(BuildContext context) child;

  @override
  State<Fold> createState() => _FoldState();
}

class _FoldState extends State<Fold> {
  bool _open = false;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: Semantics(
          expanded: _open,
          child: Press(
            widget.title,
            look: Look.quiet,
            icon: _open ? Icons.expand_less : Icons.expand_more,
            onPressed: () => setState(() => _open = !_open),
          ),
        ),
      ),
      if (_open) Padding(padding: const EdgeInsets.only(top: 6, bottom: 16), child: widget.child(context)),
    ],
  );
}

/// One of many, with a field to search in. [onAdd] makes a new one on the way.
Future<Chosen?> choose(
  BuildContext context, {
  required String title,
  required List<Option> options,
  String? none,
  Set<String>? many,
  Future<Option?> Function()? onAdd,
}) {
  hideKeyboard();
  return Navigator.of(context).push<Chosen>(
    MaterialPageRoute(
      fullscreenDialog: true,
      builder: (_) => _Choose(title: title, options: options, none: none, many: many, onAdd: onAdd),
    ),
  );
}

typedef Option = ({String value, String label, String? note});

/// What was chosen. Null inside means that the person wants none.
class Chosen {
  const Chosen(this.one, [this.many = const {}]);

  final Option? one;
  final Set<String> many;
}

class _Choose extends StatefulWidget {
  const _Choose({required this.title, required this.options, this.none, this.many, this.onAdd});

  final String title;
  final List<Option> options;
  final String? none;
  final Set<String>? many;
  final Future<Option?> Function()? onAdd;

  @override
  State<_Choose> createState() => _ChooseState();
}

class _ChooseState extends State<_Choose> {
  String _words = '';
  late final Set<String>? _many = widget.many == null ? null : {...widget.many!};

  @override
  Widget build(BuildContext context) {
    final t = context.t, words = _words.trim().toLowerCase();
    final found = [
      for (final one in widget.options)
        if ('${one.label} ${one.note ?? ''}'.toLowerCase().contains(words)) one,
    ];
    return Screen(
      title: widget.title,
      bottom: _many == null
          ? null
          : Press(
              '${t('app.done')} (${t('app.chosen', {'n': _many.length})})',
              look: Look.full,
              onPressed: () => Navigator.pop(context, Chosen(null, _many)),
            ),
      children: [
        if (widget.onAdd != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: Press(
              t('works.add_new'),
              icon: Icons.add,
              onPressed: () async {
                final made = await widget.onAdd!();
                if (made != null && context.mounted) {
                  Navigator.pop(context, Chosen(made));
                }
              },
            ),
          ),
        if (widget.options.length > 8)
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: Labelled(
              t('app.search'),
              TextField(
                decoration: const InputDecoration(prefixIcon: Icon(Icons.search)),
                onChanged: (value) => setState(() => _words = value),
              ),
            ),
          ),
        if (found.isEmpty)
          Empty(t(widget.options.isEmpty ? 'works.nothing_to_choose' : 'works.nothing_found'))
        else
          Sheet(
            children: [
              if (widget.none != null && words.isEmpty)
                ListTile(title: Text(widget.none!), onTap: () => Navigator.pop(context, const Chosen(null))),
              for (final one in found.take(200))
                _many == null
                    ? ListTile(
                        title: Text(one.label),
                        subtitle: one.note == null ? null : Text(one.note!),
                        onTap: () => Navigator.pop(context, Chosen(one)),
                      )
                    : CheckboxListTile(
                        controlAffinity: ListTileControlAffinity.leading,
                        title: Text(one.label),
                        subtitle: one.note == null ? null : Text(one.note!),
                        value: _many.contains(one.value),
                        onChanged: (on) => setState(() => on == true ? _many.add(one.value) : _many.remove(one.value)),
                      ),
            ],
          ),
      ],
    );
  }
}

/// A box that shows what was chosen and opens the list.
class ChooseBox extends StatelessWidget {
  const ChooseBox({required this.shown, required this.onTap, this.look = const InputDecoration(), super.key});

  final String? shown;
  final VoidCallback onTap;
  final InputDecoration look;

  @override
  Widget build(BuildContext context) => InkWell(
    borderRadius: BorderRadius.circular(10),
    onTap: onTap,
    child: Semantics(
      button: true,
      child: InputDecorator(
        decoration: look.copyWith(suffixIcon: const Icon(Icons.arrow_drop_down)),
        child: Text(
          shown ?? context.t('common.choose'),
          style: shown == null ? TextStyle(color: context.tones.soft) : null,
        ),
      ),
    ),
  );
}

/// Boxes beside each other, as many as fit. All in a row are as high as the highest.
class Grid extends StatelessWidget {
  const Grid({required this.children, required this.least, this.gap = 12, super.key});

  final List<Widget> children;

  /// How wide a box must be, for letters of the usual size.
  final double least;
  final double gap;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, box) {
      final wanted = MediaQuery.textScalerOf(context).scale(least);
      final many = ((box.maxWidth + gap) / (wanted + gap)).floor().clamp(1, 6);
      return Column(
        spacing: gap,
        children: [
          for (var n = 0; n < children.length; n += many)
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: gap,
                children: [
                  for (var k = n; k < n + many; k++)
                    Expanded(child: k < children.length ? children[k] : const SizedBox.shrink()),
                ],
              ),
            ),
        ],
      );
    },
  );
}
