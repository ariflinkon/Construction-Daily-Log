import '../base.dart';
import '../form.dart';
import 'book.dart';
import 'chart.dart';
import 'files.dart';
import 'known.dart';
import 'links.dart';
import 'pieces.dart';

/// These look at today and not at a period.
const _now = {
  'todo',
  'risk',
  'dues',
  'final_cost',
  'partners',
  'final_account',
  'boq',
  'orders',
  's_curve',
  'lookahead',
  'phase_grid',
  'liability',
  'handover',
  'flats',
  'cash_forecast',
  'saved',
  'quotes',
  'stock',
  'subcontractors',
};

/// One report: filters, numbers, charts and tables, and the same as a file.
class FigureScreen extends StatefulWidget {
  const FigureScreen(this.name, {this.project, this.from, this.to, this.subject, super.key});

  final String name;
  final String? project;
  final String? from;
  final String? to;
  final String? subject;

  @override
  State<FigureScreen> createState() => _FigureScreenState();
}

class _FigureScreenState extends State<FigureScreen> {
  late String? _project = widget.project, _from = widget.from, _to = widget.to, _subject = widget.subject;

  @override
  Widget build(BuildContext context) => Known(
    ask: (works) => works.figures(),
    whole: true,
    builder: (context, all) => _page(context, all.figures.where((one) => one.name == widget.name).firstOrNull),
  );

  Widget _page(BuildContext context, FiguresFiguresItem? about) {
    final site = Site.of(context), t = context.t;
    if (about == null) {
      return Screen(title: t('works.report'), children: [Notice(t('works.no_right'))]);
    }
    return Screen(
      title: about.title,
      note: about.about,
      onRefresh: () => refresh(site),
      children: [
        if (!about.open)
          const NotInPlan()
        else ...[
          Padding(
            padding: const EdgeInsets.only(bottom: 20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                ProjectPick(
                  value: _project,
                  all: t('works.all_projects'),
                  onChanged: (value) => setState(() => _project = value),
                ),
                if (about.subjects.isNotEmpty)
                  Known(
                    quiet: true,
                    ask: (works) => works.choices(about.subjects, _project),
                    waiting: const SizedBox.shrink(),
                    builder: (context, choices) => Labelled(
                      t('works.about_whom'),
                      ChooseBox(
                        shown: _subject == null
                            ? t('works.all')
                            : choices.items.where((one) => one.id == _subject).firstOrNull?.title ?? '—',
                        onTap: () async {
                          final answer = await choose(
                            context,
                            title: t('works.about_whom'),
                            none: t('works.all'),
                            options: [
                              for (final one in choices.items)
                                (value: one.id, label: one.title, note: t.num_(one.number)),
                            ],
                          );
                          if (answer != null && mounted) {
                            setState(() => _subject = answer.one?.value);
                          }
                        },
                      ),
                    ),
                  ),
              ],
            ),
          ),
          Known(
            ask: (works) => works.figure(widget.name, project: _project, from: _from, to: _to, subject: _subject),
            builder: (context, figure) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (!_now.contains(widget.name))
                  Padding(
                    padding: const EdgeInsets.only(bottom: 20),
                    child: Wrap(
                      spacing: 10,
                      runSpacing: 10,
                      children: [
                        _day(context, t('field.from'), figure.from, (day) {
                          _from = day;
                          _to = figure.to;
                        }),
                        _day(context, t('field.to'), figure.to, (day) {
                          _from = figure.from;
                          _to = day;
                        }),
                      ],
                    ),
                  ),
                FigureView(figure),
                _Files(widget.name, figure, project: _project, subject: _subject),
              ],
            ),
          ),
        ],
      ],
    );
  }

  Widget _day(BuildContext context, String name, String value, void Function(String day) use) => Press(
    '$name: ${context.t.date(value)}',
    icon: Icons.calendar_today_outlined,
    onPressed: () async {
      final picked = await showDatePicker(
        context: context,
        initialDate: DateTime.parse(value),
        firstDate: DateTime(2000),
        lastDate: DateTime(DateTime.parse(value).year + 20),
      );
      if (picked != null && mounted) {
        setState(() => use(picked.toIso8601String().substring(0, 10)));
      }
    },
  );
}

/// The report as a file, to show or to send on.
class _Files extends StatelessWidget {
  const _Files(this.name, this.figure, {this.project, this.subject});

  final String name;
  final Figure figure;
  final String? project;
  final String? subject;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    Future<List<int>> load(String format) => site.client.figureFile(
      name,
      format: format,
      language: t.locale,
      projectId: project,
      from: figure.from,
      to: figure.to,
      subjectId: subject,
    );
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Wrap(
        spacing: 10,
        runSpacing: 10,
        children: [
          Doing(
            label: 'PDF',
            icon: Icons.picture_as_pdf_outlined,
            work: () async {
              final file = site.store.file('kept/$name.pdf');
              await file.writeAsBytes(await load('pdf'));
              if (context.mounted) {
                await showFile(context, file, '$name-${figure.to}.pdf');
              }
            },
          ),
          if (site.works.has('excel')) ...[
            for (final (format, label) in const [('xlsx', 'Excel'), ('csv', 'CSV')])
              Builder(
                builder: (context) => Doing(
                  label: label,
                  icon: Icons.table_view_outlined,
                  work: () => hand(context, '$name-${figure.to}.$format', () => load(format)),
                ),
              ),
            if (name == 'cashbook')
              Press(
                'Tally',
                onPressed: () => go(
                  context,
                  FormPage(
                    title: t('tally.title'),
                    send: t('tally.download'),
                    above: Text(t('tally.note')),
                    values: {'from': figure.from, 'to': figure.to},
                    fields: [
                      Field('from', t('field.from'), kind: Input.date),
                      Field('to', t('field.to'), kind: Input.date),
                    ],
                    onSend: (values) => hand(
                      context,
                      'tally-${values['from']}-${values['to']}.xml',
                      () => site.client.tally(from: values['from'] as String, to: values['to'] as String),
                    ),
                  ),
                ),
              ),
          ],
        ],
      ),
    );
  }
}

const _signs = {'good': Icons.check_circle_outline, 'warn': Icons.warning_amber_outlined, 'bad': Icons.error_outline};

Color? _ink(BuildContext context, String? tone) => switch (tone) {
  'good' => context.tones.good,
  'warn' => context.tones.gap,
  'bad' => context.tones.stop,
  _ => null,
};

class FigureView extends StatelessWidget {
  const FigureView(this.figure, {super.key});

  final Figure figure;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (figure.cards.isNotEmpty) Padding(padding: const EdgeInsets.only(bottom: 20), child: _Cards(figure)),
      for (final chart in figure.charts) Padding(padding: const EdgeInsets.only(bottom: 16), child: ChartView(chart)),
      for (final table in figure.tables) _table(context, table),
      if (figure.note != null) Text(figure.note!, style: context.styles.bodySmall),
    ],
  );

  Widget _table(BuildContext context, FigureTablesItem table) {
    final t = context.t;
    // Signing lines are for the printed page.
    final columns = [
      for (final column in table.columns)
        if (column.type != 'sign') column,
    ];
    String cell(FigureTablesItemColumnsItem column, Json row) =>
        show(t, column.type, row[column.key], words: column.type == 'status' ? figure.words.status : figure.words.pick);
    Widget first(Json row) {
      final href = row['href'] as String?, tone = row['tone'] as String?;
      final words = Row(
        mainAxisSize: MainAxisSize.min,
        spacing: 6,
        children: [
          if (_signs[tone] case final IconData sign) Icon(sign, size: 18, color: _ink(context, tone)),
          Flexible(
            child: Text(
              cell(columns.first, row),
              style: href == null ? null : TextStyle(color: context.tones.teal, fontWeight: FontWeight.w500),
            ),
          ),
        ],
      );
      return href == null
          ? words
          : MergeSemantics(
              child: InkWell(
                onTap: () => follow(context, href),
                child: Semantics(
                  button: true,
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
                    child: Align(alignment: AlignmentDirectional.centerStart, widthFactor: 1, child: words),
                  ),
                ),
              ),
            );
    }

    return Section(
      title: table.title,
      child: table.rows.isEmpty
          ? Sheet(
              padding: const EdgeInsets.all(20),
              children: [Text(t('works.nothing'), style: TextStyle(color: context.tones.soft))],
            )
          : WideTable(
              columns: [for (final column in columns) TableHead(column.label, number: isNumber(column.type))],
              rows: [
                for (final row in table.rows)
                  [first(row), for (final column in columns.skip(1)) Text(cell(column, row))],
              ],
              total: table.total == null
                  ? null
                  : [
                      for (final (n, column) in columns.indexed)
                        Text(
                          table.total!.containsKey(column.key)
                              ? cell(column, table.total!)
                              : n == 0
                              ? t('works.total')
                              : '',
                        ),
                    ],
            ),
    );
  }
}

class _Cards extends StatelessWidget {
  const _Cards(this.figure);

  final Figure figure;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return Grid(
      least: 150,
      children: [
        for (final card in figure.cards)
          Material(
            color: context.tones.sheet,
            clipBehavior: Clip.antiAlias,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
              side: BorderSide(color: context.tones.line),
            ),
            child: MergeSemantics(
              child: InkWell(
                onTap: card.href == null ? null : () => follow(context, card.href!),
                child: Semantics(
                  button: card.href != null,
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(child: Text(card.label, style: context.styles.bodySmall)),
                            if (_signs[card.tone] case final IconData sign)
                              Icon(sign, size: 18, color: _ink(context, card.tone)),
                          ],
                        ),
                        Text(
                          isMoney(card.type) && card.value is num
                              ? taka(t, card.value! as num)
                              : RegExp(r'^\d+/\d+$').hasMatch('${card.value}')
                              ? t.num_('${card.value}')
                              : show(t, card.type, card.value, words: figure.words.pick),
                          style: context.styles.titleLarge!.copyWith(color: _ink(context, card.tone)),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}
