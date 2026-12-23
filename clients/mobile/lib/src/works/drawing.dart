import 'dart:io';
import 'dart:ui' as ui;

import 'package:pdfrx/pdfrx.dart';

import '../base.dart';
import '../form.dart';
import 'book.dart';
import 'files.dart';
import 'known.dart';
import 'pieces.dart';
import 'record.dart';
import 'record_form.dart';

/// A drawing with the snags on it, each at its own place.
class DrawingScreen extends StatefulWidget {
  const DrawingScreen(this.id, {super.key});

  final String id;

  @override
  State<DrawingScreen> createState() => _DrawingScreenState();
}

class _DrawingScreenState extends State<DrawingScreen> {
  String? _file;
  bool _adding = false;

  @override
  Widget build(BuildContext context) => WithKinds(
    waiting: Screen(title: '', children: [Waiting(context.t('common.loading'))]),
    builder: (context, kinds) => Screen(
      title: kinds['drawing']?.label ?? context.t('drawing.sheet'),
      onRefresh: () => refresh(Site.read(context)),
      children: [
        Known(
          ask: (works) => works.record(widget.id),
          builder: (context, record) => Known(
            quiet: true,
            ask: (works) => works.every('snag', record.project?.id, ref: record.id),
            waiting: _page(context, record, const [], kinds),
            builder: (context, pins) => _page(context, record, pins.items, kinds),
          ),
        ),
      ],
    ),
  );

  Widget _page(BuildContext context, Record record, List<RecordLine> snags, Map<String, Kind> kinds) {
    final site = Site.of(context), t = context.t;
    final pins = [
      for (final one in snags)
        if (one.data['drawing'] == record.id && one.data['x'] is num && one.data['y'] is num) one,
    ];
    final file = record.files.where((one) => one.id == _file).firstOrNull ?? record.files.firstOrNull;
    // The places belong to the first file. On another one they would point at nothing.
    final first = file != null && file.id == record.files.first.id;
    final mayPin =
        first && site.works.has('pins') && record.project != null && kinds['snag'] != null && site.adds(kinds['snag']!);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(record.title, style: context.styles.headlineSmall),
        Padding(
          padding: const EdgeInsets.only(top: 4, bottom: 14),
          child: Wrap(
            spacing: 10,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                [t.num_(record.number), ?record.project?.name].join(' · '),
                style: TextStyle(color: context.tones.soft),
              ),
              StepTag(record.status, record.statusLabel),
              Press(t('drawing.details'), look: Look.quiet, onPressed: () => go(context, RecordScreen(record.id))),
            ],
          ),
        ),
        if (record.status == 'old') Notice(t('drawing.old'), tone: Tone.stop),
        if (record.files.length > 1)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Labelled(
              t('works.files'),
              Pick(
                value: file!.id,
                options: [for (final one in record.files) (one.id, one.name)],
                onChanged: (value) => setState(() => _file = value),
              ),
            ),
          ),
        if (mayPin)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 8,
              children: [
                Press(
                  t('drawing.pin'),
                  icon: Icons.add_location_alt_outlined,
                  look: _adding ? Look.full : Look.plain,
                  onPressed: () => setState(() => _adding = !_adding),
                ),
                if (_adding) Text(t('drawing.pin_note')),
              ],
            ),
          ),
        if (file == null)
          Notice(t('drawing.no_file'))
        else
          Sheets(
            file,
            key: ValueKey(file.id),
            pins: first ? pins : const [],
            onPick: !_adding || !mayPin ? null : (x, y) => _pin(record, x, y),
          ),
        const SizedBox(height: 24),
        RecordFiles(record),
        if (pins.isNotEmpty)
          Section(
            title: t('drawing.pins', {'n': pins.length}),
            child: RecordList([for (final one in pins) (one, one.data['place'] as String?)]),
          ),
      ],
    );
  }

  Future<void> _pin(Record record, double x, double y) async {
    final saved = await go<Saved>(
      context,
      RecordFormScreen(
        'snag',
        project: record.project!.id,
        start: (
          data: {'type': 'snag', 'drawing': record.id, 'x': x, 'y': y, 'date': dayOf(clock.now())},
          lines: const {},
          refs: {
            record.id: {'title': record.title, 'kind': 'drawing'},
          },
        ),
      ),
    );
    if (saved != null && mounted) {
      setState(() => _adding = false);
      say(context, context.t(saved.record == null ? 'app.paper_waits' : 'common.saved'));
    }
  }
}

/// The pages of a drawing. Two fingers make it larger.
class Sheets extends StatefulWidget {
  const Sheets(this.file, {required this.pins, this.onPick, super.key});

  final RecordFile file;
  final List<RecordLine> pins;
  final void Function(double x, double y)? onPick;

  @override
  State<Sheets> createState() => _SheetsState();
}

class _SheetsState extends State<Sheets> {
  File? _file;
  PdfDocument? _pdf;
  ui.Image? _picture;
  int _page = 1;
  bool _failed = false;
  final _view = TransformationController();

  @override
  void initState() {
    super.initState();
    _open();
  }

  @override
  void dispose() {
    _picture?.dispose();
    _pdf?.dispose().ignore();
    _view.dispose();
    super.dispose();
  }

  Future<void> _open() async {
    final site = Site.read(context), one = widget.file;
    setState(() => _failed = false);
    try {
      final file = await keptFile(
        site,
        '${one.id}.${one.name.split('.').last.toLowerCase()}',
        () => site.client.recordFile(one.id),
      );
      _file = file;
      if (one.mime == 'application/pdf') {
        await pdfrxFlutterInitialize();
        final pdf = await PdfDocument.openFile(file.path);
        if (!mounted) {
          await pdf.dispose();
          return;
        }
        _pdf = pdf;
        await _draw(1);
      } else {
        // Drawings are large. Twice the width of a phone is enough to read, and fits into its memory.
        final codec = await ui.instantiateImageCodec(
          await file.readAsBytes(),
          targetWidth: 2400,
          allowUpscaling: false,
        );
        _take((await codec.getNextFrame()).image, 1);
      }
    } on Exception {
      if (mounted) {
        setState(() => _failed = true);
      }
    }
  }

  Future<void> _draw(int page) async {
    final sheet = _pdf!.pages[page - 1], width = 2400.0;
    final drawn = await sheet.render(
      fullWidth: width,
      fullHeight: width * sheet.height / sheet.width,
      backgroundColor: 0xffffffff,
    );
    if (drawn == null) {
      throw const FormatException('empty page');
    }
    final image = await drawn.createImage();
    drawn.dispose();
    _take(image, page);
  }

  void _take(ui.Image image, int page) {
    if (!mounted) {
      image.dispose();
      return;
    }
    setState(() {
      _picture?.dispose();
      _picture = image;
      _page = page;
      _view.value = Matrix4.identity();
    });
  }

  void _zoom(double by) {
    final now = _view.value.getMaxScaleOnAxis(), next = (now * by).clamp(1.0, 8.0);
    setState(
      () => _view.value = next == 1
          ? Matrix4.identity()
          : (_view.value.clone()..scaleByDouble(next / now, next / now, 1, 1)),
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, picture = _picture, pages = _pdf?.pages.length ?? 1;
    if (_failed) {
      return Notice(
        t('drawing.failed'),
        tone: Tone.gap,
        actions: [
          Press(t('common.try_again'), onPressed: _open),
          if (_file != null)
            Press(t('drawing.open_file'), onPressed: () => showFile(context, _file!, widget.file.name)),
        ],
      );
    }
    if (picture == null) {
      return Waiting(t('drawing.opening'));
    }
    final ratio = picture.width / picture.height;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            IconButton(
              icon: const Icon(Icons.zoom_out),
              tooltip: t('drawing.smaller'),
              onPressed: () => _zoom(1 / 1.5),
            ),
            IconButton(icon: const Icon(Icons.zoom_in), tooltip: t('drawing.larger'), onPressed: () => _zoom(1.5)),
            if (pages > 1) ...[
              IconButton(
                icon: const Icon(Icons.chevron_left),
                tooltip: t('drawing.before'),
                onPressed: _page > 1 ? () => _draw(_page - 1) : null,
              ),
              Text(t('drawing.page', {'n': _page, 'all': pages})),
              IconButton(
                icon: const Icon(Icons.chevron_right),
                tooltip: t('drawing.after'),
                onPressed: _page < pages ? () => _draw(_page + 1) : null,
              ),
            ],
          ],
        ),
        ClipRRect(
          borderRadius: BorderRadius.circular(12),
          child: ColoredBox(
            color: context.tones.sunk,
            child: AspectRatio(
              aspectRatio: ratio.clamp(0.7, 2.2),
              child: LayoutBuilder(
                builder: (context, box) {
                  final wide = box.maxWidth / box.maxHeight > ratio;
                  final size = wide
                      ? Size(box.maxHeight * ratio, box.maxHeight)
                      : Size(box.maxWidth, box.maxWidth / ratio);
                  return InteractiveViewer(
                    transformationController: _view,
                    maxScale: 8,
                    child: Center(
                      child: SizedBox.fromSize(
                        size: size,
                        child: AnimatedBuilder(
                          animation: _view,
                          builder: (context, sheet) {
                            // The pins keep their size while the drawing grows.
                            final small = 1 / _view.value.getMaxScaleOnAxis();
                            return Stack(
                              clipBehavior: Clip.none,
                              children: [
                                sheet!,
                                if (_page == 1)
                                  for (final one in widget.pins)
                                    Positioned(
                                      left: (one.data['x'] as num) * size.width - 24,
                                      top: (one.data['y'] as num) * size.height - 44,
                                      child: Transform.scale(
                                        scale: small,
                                        alignment: const Alignment(0, 0.83),
                                        child: _Pin(one),
                                      ),
                                    ),
                              ],
                            );
                          },
                          child: Semantics(
                            label: t('drawing.sheet'),
                            child: GestureDetector(
                              onTapUp: widget.onPick == null || _page != 1
                                  ? null
                                  : (touch) => widget.onPick!(
                                      _part(touch.localPosition.dx / size.width),
                                      _part(touch.localPosition.dy / size.height),
                                    ),
                              child: RawImage(image: picture, fit: BoxFit.fill, width: size.width, height: size.height),
                            ),
                          ),
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ),
      ],
    );
  }

  static double _part(double value) => double.parse(value.clamp(0, 1).toStringAsFixed(5));
}

class _Pin extends StatelessWidget {
  const _Pin(this.one);

  final RecordLine one;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: one.title,
    excludeSemantics: true,
    child: GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => go(context, RecordScreen(one.id)),
      child: SizedBox.square(
        dimension: 48,
        child: Center(
          child: Container(
            width: 32,
            height: 32,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: one.status == 'closed' ? const Color(0xff0f7f5f) : const Color(0xffb42318),
              shape: BoxShape.circle,
              border: Border.all(color: Colors.white, width: 2),
            ),
            child: Text(
              context.t.num_(int.tryParse(one.number.split('-').last) ?? one.number),
              textScaler: TextScaler.noScaling,
              style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700, height: 1.2),
            ),
          ),
        ),
      ),
    ),
  );
}
