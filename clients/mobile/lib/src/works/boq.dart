import '../base.dart';
import '../form.dart';
import 'book.dart';
import 'pieces.dart';

/// A BOQ out of Excel. The server guesses the columns, and a person sees every line before anything is kept.
class BoqScreen extends StatefulWidget {
  const BoqScreen({this.project, super.key});

  final String? project;

  @override
  State<BoqScreen> createState() => _BoqScreenState();
}

class _BoqScreenState extends State<BoqScreen> {
  late String? _project = widget.project ?? Site.read(context).store.projects().firstOrNull?.id;
  ReadBoq? _read;
  Map<String, int?> _which = {};
  int _sent = 0;

  // One key for each piece, so that sending again never makes a line twice.
  List<String> _keys = [];

  static const _piece = 200;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, read = _read;
    final title = t('boq.title');
    if (!site.works.has('boq')) {
      return Screen(title: title, children: const [NotInPlan()]);
    }
    if (!site.running || site.tooOld || !(site.rights?.planWrite ?? false)) {
      return Screen(title: title, children: [Notice(t('works.no_right'))]);
    }
    final found = read == null ? null : boqRows(read.rows, read.head, _which);
    final widest = [0, ...?read?.rows.map((row) => row.length)].reduce((a, b) => a > b ? a : b);
    String column(int n) {
      final head = read!.head == null || n >= read.rows[read.head!].length ? null : read.rows[read.head!][n];
      return '${String.fromCharCode(65 + n)}${head == null ? '' : ': $head'}';
    }

    return Screen(
      title: title,
      note: t('boq.note'),
      bottom: found == null || found.rows.isEmpty
          ? null
          : Doing(
              label: _sent > 0 ? t('boq.saving', {'n': _sent}) : t('boq.save', {'n': found.rows.length}),
              look: Look.full,
              work: () => _keep(found.rows),
            ),
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            if (_sent == 0) ProjectPick(value: _project, onChanged: (value) => setState(() => _project = value)),
            Doing(
              label: t(read == null ? 'boq.choose' : 'boq.other_file'),
              icon: Icons.upload_file,
              look: read == null ? Look.full : Look.plain,
              work: () async {
                final file = (await site.phone.chooseFiles(sheets: true)).firstOrNull;
                if (file == null) {
                  return;
                }
                final answer = await site.client.readBoq(file);
                if (mounted) {
                  setState(() {
                    _read = answer;
                    _which = {for (final name in boqColumns) name: (answer.columns[name] as num?)?.toInt()};
                    _sent = 0;
                    _keys = [];
                  });
                }
              },
            ),
            const SizedBox(height: 6),
          ],
        ),
        if (read != null && found != null) ...[
          if (_sent == 0)
            Section(
              title: t('boq.columns'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  for (final name in boqColumns)
                    Labelled(
                      t('boq.$name'),
                      Pick(
                        value: _which[name]?.toString(),
                        none: t('works.none'),
                        options: [for (var n = 0; n < widest; n++) ('$n', column(n))],
                        onChanged: (value) => setState(() => _which[name] = value == null ? null : int.parse(value)),
                      ),
                    ),
                ],
              ),
            ),
          Section(
            title: t('boq.found', {'n': found.rows.length}),
            note: found.left > 0 ? t('boq.left', {'n': found.left}) : null,
            child: found.rows.isEmpty
                ? Empty(t('works.nothing'))
                : WideTable(
                    columns: [
                      for (final name in const ['item_no', 'about', 'unit']) TableHead(t('boq.$name')),
                      for (final name in const ['qty', 'rate']) TableHead(t('boq.$name'), number: true),
                      TableHead(t('works.amount'), number: true),
                    ],
                    rows: [
                      for (final row in found.rows)
                        [
                          Text('${row['item_no'] ?? ''}'),
                          Text('${row['about']}'),
                          Text(t.label('units', '${row['unit']}')),
                          Text(show(t, 'qty', row['qty'])),
                          Text(show(t, 'rate', row['rate'])),
                          Text(
                            show(t, 'money', row['rate'] == null ? null : (row['qty'] as num) * (row['rate'] as num)),
                          ),
                        ],
                    ],
                    total: [
                      Text(t('works.total')),
                      for (var n = 0; n < 4; n++) const Text(''),
                      Text(
                        taka(
                          t,
                          found.rows.fold<num>(
                            0,
                            (sum, row) => sum + (row['qty'] as num) * ((row['rate'] as num?) ?? 0),
                          ),
                        ),
                      ),
                    ],
                  ),
          ),
        ],
      ],
    );
  }

  /// In pieces, so that a long BOQ does not run into the time limit of the host.
  Future<void> _keep(List<Json> rows) async {
    final site = Site.read(context), project = _project;
    if (project == null) {
      say(context, site.texts('boq.need_project'));
      return;
    }
    if (_sent == 0) {
      _keys = [for (var at = 0; at < rows.length; at += _piece) newId()];
    }
    while (_sent < rows.length) {
      await site.works.change(
        (client) =>
            client.importBoq(project, {'rows': rows.skip(_sent).take(_piece).toList()}, key: _keys[_sent ~/ _piece]),
      );
      if (!mounted) {
        return;
      }
      setState(() => _sent += _piece);
    }
    if (mounted) {
      await Navigator.of(context)
          .pushReplacement<void, void>(MaterialPageRoute(builder: (_) => BookScreen('boq', project: project)));
    }
  }
}
