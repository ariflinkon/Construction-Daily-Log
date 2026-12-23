import '../base.dart';
import '../form.dart';
import 'known.dart';
import 'links.dart';
import 'pieces.dart';
import 'record_form.dart';

const _bars = [8, 10, 12, 16, 20, 22, 25, 28, 32];

/// Quick sums for concrete and bars. Nothing is kept; the bar schedule has its own book.
class CalculatorScreen extends StatefulWidget {
  const CalculatorScreen({super.key});

  @override
  State<CalculatorScreen> createState() => _CalculatorScreenState();
}

class _CalculatorScreenState extends State<CalculatorScreen> {
  final Map<String, String> _form = {
    'unit': 'ft',
    'count': '1',
    'mix': concreteMixes[1],
    'dry': '1.54',
    'waste': '3',
    'water': '0.5',
    'dia': '16',
    'bar_unit': 'ft',
    'bars': '1',
  };

  num? _read(String name) => readNumber(_form[name] ?? '').value;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    Widget number(String name, String label) => Labelled(
      label,
      TextFormField(
        key: ValueKey(name),
        initialValue: t.num_(_form[name] ?? ''),
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        onChanged: (value) => setState(() => _form[name] = value),
      ),
    );
    Widget pick(String name, String label, List<(String, String)> options) => Labelled(
      label,
      Pick(value: _form[name], options: options, onChanged: (value) => setState(() => _form[name] = value!)),
    );
    final units = [('ft', t('calculator.feet')), ('m', t('calculator.metres'))];
    if (!site.works.has('calculator')) {
      return Screen(title: t('calculator.title'), children: const [NotInPlan()]);
    }
    final sides = [
      for (final name in const ['length', 'width', 'height', 'count']) _read(name) ?? 0,
    ];
    final cft = sides.reduce((a, b) => a * b) * (_form['unit'] == 'm' ? cftInCubicMetre : 1);
    final (dry, water) = (_read('dry') ?? 0, _read('water'));
    final need = cft > 0 && dry > 0 && water != null
        ? concreteFor(cft, _form['mix']!, dry: dry, waste: _read('waste') ?? 0, water: water)
        : null;
    final metres = (_read('bar_length') ?? 0) * (_read('bars') ?? 0) * (_form['bar_unit'] == 'ft' ? 0.3048 : 1);
    return Screen(
      title: t('calculator.title'),
      note: t('calculator.note'),
      children: [
        Section(
          title: t('calculator.concrete'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              Grid(
                least: 140,
                children: [
                  pick('unit', t('calculator.unit'), units),
                  number('length', t('calculator.length')),
                  number('width', t('calculator.width')),
                  number('height', t('calculator.height')),
                  number('count', t('calculator.count')),
                  number('waste', t('calculator.waste')),
                ],
              ),
              pick('mix', t('calculator.mix'), [for (final mix in concreteMixes) (mix, t.num_(mix))]),
              Grid(
                least: 140,
                children: [number('dry', t('calculator.dry')), number('water', t('calculator.water_ratio'))],
              ),
              _Answer([
                if (need != null) ...[
                  (
                    t('calculator.volume'),
                    '${t.amount(rounded(cft, 1))} ${t('units.cft')} (${t.amount(need.m3)} ${t('units.m3')})',
                  ),
                  (t('calculator.cement'), '${t.amount(need.bags)} ${t('units.bag')} (${t.amount(need.exact)})'),
                  (t('calculator.sand'), '${t.amount(need.sand)} ${t('units.cft')}'),
                  (t('calculator.stone'), '${t.amount(need.stone)} ${t('units.cft')}'),
                  (t('calculator.water'), '${t.amount(need.water)} ${t('units.litre')}'),
                ],
              ]),
              Text(t('calculator.rule'), style: context.styles.bodySmall),
            ],
          ),
        ),
        Section(
          title: t('calculator.bars'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              Grid(
                least: 140,
                children: [
                  pick('dia', t('calculator.dia'), [for (final dia in _bars) ('$dia', '${t.num_(dia)} mm')]),
                  pick('bar_unit', t('calculator.unit'), units),
                  number('bar_length', t('calculator.bar_length')),
                  number('bars', t('calculator.count')),
                ],
              ),
              _Answer([
                if (metres > 0)
                  (
                    t('calculator.bars'),
                    '${t.amount(rounded(barWeight(num.parse(_form['dia']!), metres)))} ${t('units.kg')} (${t.amount(rounded(metres))} ${t('units.m')})',
                  ),
              ]),
              Text(t('calculator.bar_rule'), style: context.styles.bodySmall),
              WithKinds(
                waiting: const SizedBox.shrink(),
                builder: (context, kinds) => kinds['rebar'] == null || !site.adds(kinds['rebar']!)
                    ? const SizedBox.shrink()
                    : Press(
                        t('calculator.schedule'),
                        icon: Icons.add,
                        onPressed: () => add(context, const RecordFormScreen('rebar')),
                      ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Answer extends StatelessWidget {
  const _Answer(this.rows);

  final List<(String, String)> rows;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: DecoratedBox(
      decoration: BoxDecoration(color: context.tones.noteWash, borderRadius: BorderRadius.circular(12)),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: rows.isEmpty
            ? Text(context.t('calculator.fill'))
            : Column(
                spacing: 6,
                children: [
                  for (final (name, value) in rows)
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 12,
                      children: [
                        Expanded(flex: 2, child: Text(name)),
                        Expanded(
                          flex: 3,
                          child: Text(
                            value,
                            textAlign: TextAlign.end,
                            style: const TextStyle(fontWeight: FontWeight.w600),
                          ),
                        ),
                      ],
                    ),
                ],
              ),
      ),
    ),
  );
}
