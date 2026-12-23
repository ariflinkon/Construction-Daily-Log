import 'dart:math';

import '../base.dart';
import 'pieces.dart';

/// The same colours as on the website, for up to three rows of numbers.
List<Color> chartColors(BuildContext context) => Theme.of(context).brightness == Brightness.light
    ? const [Color(0xff0f7f5f), Color(0xfff58a3c), Color(0xff257de0)]
    : const [Color(0xff2fa377), Color(0xffe76624), Color(0xff338ced)];

final _day = RegExp(r'^\d{4}-\d{2}-\d{2}$');
final _month = RegExp(r'^\d{4}-\d{2}$');

class ChartView extends StatelessWidget {
  const ChartView(this.chart, {super.key});

  final FigureChartsItem chart;

  @override
  Widget build(BuildContext context) {
    final t = context.t, colors = chartColors(context), type = chart.unit ?? 'money';
    final all = [for (final series in chart.series) ...series.values.nonNulls];
    String value(num? one) => type == 'money' && one != null ? taka(t, one) : show(t, type, one);
    String name(String label) => _day.hasMatch(label)
        ? t.day(label)
        : _month.hasMatch(label)
        ? t.month('$label-15')
        : label;
    if (all.every((one) => one == 0)) {
      return Sheet(
        padding: const EdgeInsets.all(16),
        children: [
          Column(
            spacing: 12,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(chart.title, style: context.styles.titleSmall),
              Text(t('chart.nothing'), style: TextStyle(color: context.tones.soft)),
            ],
          ),
        ],
      );
    }
    // Names of things need room to be read, so those bars lie down.
    final lying = chart.type == 'bar' && !chart.labels.any((label) => _day.hasMatch(label) || _month.hasMatch(label));
    final most = all.map((one) => one.abs()).reduce(max);
    return Sheet(
      padding: const EdgeInsets.all(16),
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Text(chart.title, style: context.styles.titleSmall),
            if (chart.series.length > 1)
              Wrap(
                spacing: 16,
                runSpacing: 4,
                children: [
                  for (final (n, series) in chart.series.indexed)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: 6,
                      children: [
                        DecoratedBox(
                          decoration: BoxDecoration(color: colors[n % 3], borderRadius: BorderRadius.circular(2)),
                          child: const SizedBox.square(dimension: 10),
                        ),
                        Flexible(child: Text(series.label, style: context.styles.bodySmall)),
                      ],
                    ),
                ],
              ),
            if (lying)
              for (final (n, label) in chart.labels.indexed)
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(label, style: context.styles.bodySmall!.copyWith(color: context.tones.ink)),
                      for (final (s, series) in chart.series.indexed)
                        Padding(
                          padding: const EdgeInsets.only(top: 3),
                          child: Row(
                            spacing: 10,
                            children: [
                              Expanded(
                                flex: 3,
                                child: Align(
                                  alignment: AlignmentDirectional.centerStart,
                                  child: FractionallySizedBox(
                                    widthFactor: max(0.01, (series.values[n] ?? 0).abs() / most),
                                    child: DecoratedBox(
                                      decoration: BoxDecoration(
                                        color: colors[s % 3],
                                        borderRadius: const BorderRadius.horizontal(right: Radius.circular(4)),
                                      ),
                                      child: const SizedBox(height: 12),
                                    ),
                                  ),
                                ),
                              ),
                              Expanded(
                                flex: 2,
                                child: Text(
                                  value(series.values[n]),
                                  textAlign: TextAlign.end,
                                  semanticsLabel: chart.series.length > 1
                                      ? '${series.label}: ${value(series.values[n])}'
                                      : null,
                                  style: context.styles.bodySmall!.copyWith(color: context.tones.ink),
                                ),
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
                )
            else ...[
              _Standing(chart, name: name, value: value),
              Fold(
                title: t('chart.numbers'),
                child: (context) => WideTable(
                  columns: [
                    const TableHead(''),
                    for (final series in chart.series) TableHead(series.label, number: true),
                  ],
                  rows: [
                    for (final (n, label) in chart.labels.indexed)
                      [Text(name(label)), for (final series in chart.series) Text(value(series.values[n]))],
                  ],
                ),
              ),
            ],
          ],
        ),
      ],
    );
  }
}

/// Bars or lines over time. A touch shows the numbers of that place.
class _Standing extends StatefulWidget {
  const _Standing(this.chart, {required this.name, required this.value});

  final FigureChartsItem chart;
  final String Function(String label) name;
  final String Function(num? value) value;

  @override
  State<_Standing> createState() => _StandingState();
}

class _StandingState extends State<_Standing> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final t = context.t, chart = widget.chart, at = _at, count = chart.labels.length;
    String brief(String label) {
      final text = widget.name(label);
      return (_month.hasMatch(label)
              ? text.split(' ').first
              : _day.hasMatch(label)
              ? t.date(label).split(' ').take(2).join(' ')
              : text)
          .characters
          .take(12)
          .toString();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        LayoutBuilder(
          builder: (context, box) {
            final plot = _Plot(
              chart: chart,
              at: at,
              colors: chartColors(context),
              tones: context.tones,
              style: context.styles.bodySmall!.copyWith(fontSize: 12, height: 1.2),
              brief: brief,
              short: (tick) => shortSum(t, tick, chart.unit),
            );
            void find(Offset place) {
              final n = plot.nearest(place.dx, box.maxWidth);
              if (n != _at) {
                setState(() => _at = n);
              }
            }

            return Semantics(
              label: '${chart.title}. ${chart.series.map((series) => series.label).join(', ')}',
              value: at == null ? null : widget.name(chart.labels[at]),
              increasedValue: '',
              decreasedValue: '',
              onIncrease: () => setState(() => _at = min(count - 1, (at ?? -1) + 1)),
              onDecrease: () => setState(() => _at = max(0, (at ?? count) - 1)),
              child: GestureDetector(
                onTapDown: (touch) => find(touch.localPosition),
                onHorizontalDragUpdate: (touch) => find(touch.localPosition),
                child: CustomPaint(size: Size(box.maxWidth, 230), painter: plot),
              ),
            );
          },
        ),
        if (at != null && at < count)
          Semantics(
            liveRegion: true,
            child: Text(
              [
                widget.name(chart.labels[at]),
                for (final series in chart.series) '${series.label}: ${widget.value(series.values[at])}',
              ].join('\n'),
              style: context.styles.bodySmall!.copyWith(color: context.tones.ink),
            ),
          ),
      ],
    );
  }
}

class _Plot extends CustomPainter {
  _Plot({
    required this.chart,
    required this.at,
    required this.colors,
    required this.tones,
    required this.style,
    required this.brief,
    required this.short,
  });

  final FigureChartsItem chart;
  final int? at;
  final List<Color> colors;
  final Tones tones;
  final TextStyle style;
  final String Function(String label) brief;
  final String Function(num tick) short;
  late final List<num> ticks = () {
    final all = [for (final series in chart.series) ...series.values.nonNulls];
    return chartScale(all.reduce(min), all.reduce(max));
  }();

  static const _left = 66.0, _right = 10.0, _top = 10.0, _bottom = 26.0;

  bool get _line => chart.type == 'line';
  int get _count => chart.labels.length;
  double _wide(double width) => width - _left - _right;
  double _x(int n, double width) =>
      _line && _count > 1 ? _left + n / (_count - 1) * _wide(width) : _left + _wide(width) / _count * (n + 0.5);

  int nearest(double x, double width) {
    final part = (x - _left) / _wide(width);
    return (_line ? (part * (_count - 1)).round() : (part * _count).floor()).clamp(0, _count - 1);
  }

  TextPainter _text(String words, {TextAlign align = TextAlign.start, double most = double.infinity}) => TextPainter(
    text: TextSpan(text: words, style: style),
    textDirection: TextDirection.ltr,
    textAlign: align,
    maxLines: 1,
    ellipsis: '…',
  )..layout(maxWidth: most);

  @override
  void paint(Canvas canvas, Size size) {
    final (low, high) = (ticks.first, ticks.last);
    double y(num value) => _top + (high - value) / (high - low) * (size.height - _top - _bottom);
    for (final tick in ticks) {
      canvas.drawLine(
        Offset(_left, y(tick)),
        Offset(size.width - _right, y(tick)),
        Paint()..color = tick == 0 ? tones.edge : tones.line,
      );
      final words = _text(short(tick), most: _left - 6);
      words.paint(canvas, Offset(_left - 6 - words.width, y(tick) - words.height / 2));
    }
    final every = (_count / max(2, (size.width - _left) ~/ 78)).ceil();
    for (var n = 0; n < _count; n += every) {
      final words = _text(brief(chart.labels[n]));
      final x = (_x(n, size.width) - words.width / 2).clamp(
        _line && n == 0 ? _left : 0.0,
        max(0.0, size.width - words.width),
      );
      words.paint(canvas, Offset(x.toDouble(), size.height - 18));
    }
    if (at case final int place when _line) {
      canvas.drawLine(
        Offset(_x(place, size.width), _top),
        Offset(_x(place, size.width), size.height - _bottom),
        Paint()..color = tones.edge,
      );
    }
    for (final (s, series) in chart.series.indexed) {
      _line ? _drawLine(canvas, size, y, s, series.values) : _drawBars(canvas, size, y, s, series.values);
    }
  }

  void _drawLine(Canvas canvas, Size size, double Function(num) y, int s, List<num?> values) {
    final path = Path();
    for (final (n, value) in values.indexed) {
      if (value != null) {
        final (x, at) = (_x(n, size.width), y(value));
        n == 0 || values[n - 1] == null ? path.moveTo(x, at) : path.lineTo(x, at);
      }
    }
    final pen = Paint()
      ..color = colors[s % 3]
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2.25
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;
    if (s == 1) {
      // Not by its colour alone.
      for (final part in path.computeMetrics()) {
        for (var from = 0.0; from < part.length; from += 11) {
          canvas.drawPath(part.extractPath(from, from + 6), pen);
        }
      }
    } else {
      canvas.drawPath(path, pen);
    }
    final alone = values.nonNulls.length == 1;
    for (final (n, value) in values.indexed) {
      if (value != null && (n == at || alone)) {
        final place = Offset(_x(n, size.width), y(value));
        canvas
          ..drawCircle(place, 6, Paint()..color = tones.sheet)
          ..drawCircle(place, 4.5, Paint()..color = colors[s % 3]);
      }
    }
  }

  void _drawBars(Canvas canvas, Size size, double Function(num) y, int s, List<num?> values) {
    final many = chart.series.length, band = _wide(size.width) / _count;
    final width = max(1.0, min(24.0, (band * 0.72 - 2 * (many - 1)) / many));
    for (final (n, value) in values.indexed) {
      if (value == null || value == 0) {
        continue;
      }
      final left = _x(n, size.width) - (many * width + 2 * (many - 1)) / 2 + s * (width + 2);
      final (top, bottom) = (min(y(value), y(0)), max(y(value), y(0)));
      final round = Radius.circular(min(4, width / 2));
      canvas.drawRRect(
        value > 0
            ? RRect.fromLTRBAndCorners(left, top, left + width, bottom, topLeft: round, topRight: round)
            : RRect.fromLTRBAndCorners(left, top, left + width, bottom, bottomLeft: round, bottomRight: round),
        Paint()..color = colors[s % 3].withValues(alpha: at == null || at == n ? 1 : 0.55),
      );
    }
  }

  @override
  bool shouldRepaint(_Plot old) => old.at != at || old.chart.json != chart.json || old.tones != tones;
}
