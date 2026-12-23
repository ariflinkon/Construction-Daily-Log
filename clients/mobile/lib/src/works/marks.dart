import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart';
import 'package:image/image.dart' as pictures;

import '../base.dart';
import '../media.dart';

/// The same colours and places as on the website, so marks from one can be changed on the other.
const _colors = ['#e02020', '#ffd400', '#1677ff', '#ffffff'];

Color _color(String text) => Color(0xff000000 | int.parse(text.substring(1), radix: 16));

/// Arrows, circles and words on a photo. They are kept on a copy; the photo itself never changes.
class MarksScreen extends StatefulWidget {
  const MarksScreen(this.photo, {super.key});

  final Photo photo;

  @override
  State<MarksScreen> createState() => _MarksScreenState();
}

class _MarksScreenState extends State<MarksScreen> {
  ui.Image? _image;
  List<Json> _shapes = [];
  Json? _now;
  String _tool = 'arrow', _ink = _colors.first;
  final _words = TextEditingController();
  String? _problem;
  bool _changed = false;

  @override
  void initState() {
    super.initState();
    _open();
  }

  @override
  void dispose() {
    _image?.dispose();
    _words.dispose();
    super.dispose();
  }

  Future<void> _open() async {
    final site = Site.read(context), photo = widget.photo;
    try {
      final shapes = photo.marked ? (await site.client.photoMarks(photo.id)).shapes : const <Json>[];
      final file = await Kept.photo(site, photo);
      final codec = await ui.instantiateImageCodec(await file.readAsBytes(), targetWidth: 1920, allowUpscaling: false);
      final image = (await codec.getNextFrame()).image;
      if (!mounted) {
        image.dispose();
        return;
      }
      setState(() {
        _image = image;
        _shapes = [...shapes];
        _problem = null;
      });
    } on ApiError catch (error) {
      if (mounted) {
        setState(() => _problem = error.text(site.texts.locale));
      }
    }
  }

  List<double> _place(Offset at, Size size) => [
    for (final part in [at.dx / size.width, at.dy / size.height]) double.parse(part.clamp(0, 1).toStringAsFixed(4)),
  ];

  void _start(Offset at, Size size) {
    if (_tool != 'text') {
      setState(
        () => _now = {
          'tool': _tool,
          'color': _ink,
          'points': [_place(at, size), _place(at, size)],
        },
      );
    }
  }

  void _move(Offset at, Size size) {
    final now = _now;
    if (now != null) {
      final points = now['points'] as List, place = _place(at, size);
      setState(
        () => now['points'] = now['tool'] == 'pen'
            ? [...points, place].skip(max(0, points.length + 1 - 600)).toList()
            : [points.first, place],
      );
    }
  }

  void _end() {
    final now = _now;
    if (now == null) {
      return;
    }
    final points = (now['points'] as List).cast<List<double>>();
    final (a, b) = (points.first, points.last);
    setState(() {
      // A mere touch draws nothing.
      if (now['tool'] == 'pen' || sqrt(pow(a[0] - b[0], 2) + pow(a[1] - b[1], 2)) > 0.01) {
        _shapes.add(now);
        _changed = true;
      }
      _now = null;
    });
  }

  Future<void> _save() async {
    final site = Site.read(context), image = _image!, size = Size(image.width.toDouble(), image.height.toDouble());
    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder)..drawImage(image, Offset.zero, Paint());
    Marks(_shapes).paint(canvas, size);
    final drawn = await recorder.endRecording().toImage(image.width, image.height);
    final pixels = await drawn.toByteData();
    drawn.dispose();
    final jpeg = await compute(_jpeg, (pixels!.buffer, image.width, image.height));
    _done(
      await site.client.markPhoto(widget.photo.id, Attachment('marks.jpg', jpeg), shapes: jsonEncode(_shapes)),
      jpeg,
    );
  }

  /// The log on the phone learns of it at once, and the server tells the others.
  void _done(Photo photo, Uint8List? jpeg) {
    final site = Site.read(context), file = site.store.file('kept/${photo.id}.marked.jpg');
    if (jpeg != null) {
      file.writeAsBytesSync(jpeg);
    } else if (file.existsSync()) {
      file.deleteSync();
    }
    site.engine.run().ignore();
    if (mounted) {
      setState(() => _changed = false);
      Navigator.pop(context, photo);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, image = _image;
    return PopScope(
      canPop: !_changed,
      onPopInvokedWithResult: (popped, _) async {
        if (!popped &&
            await ask(context, title: t('app.discard'), yes: t('app.discard_yes'), no: t('common.keep')) &&
            context.mounted) {
          setState(() => _changed = false);
          Navigator.pop(context);
        }
      },
      child: Screen(
        title: t('marks.sheet'),
        bottom: image == null
            ? null
            : _shapes.isEmpty
            ? Press(t('common.save'), look: Look.full, onPressed: null)
            : Doing(label: t('common.save'), look: Look.full, work: _save),
        children: [
          if (_problem != null)
            Notice(
              _problem!,
              tone: Tone.stop,
              actions: [Press(t('common.try_again'), onPressed: _open)],
            )
          else if (image == null)
            Waiting(t('common.loading'))
          else
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                Wrap(
                  spacing: 4,
                  runSpacing: 4,
                  children: [
                    for (final (tool, icon) in const [
                      ('arrow', Icons.north_east),
                      ('circle', Icons.circle_outlined),
                      ('pen', Icons.edit_outlined),
                      ('text', Icons.title),
                    ])
                      IconButton.outlined(
                        isSelected: _tool == tool,
                        style: _tool == tool
                            ? IconButton.styleFrom(
                                backgroundColor: context.tones.teal,
                                foregroundColor: context.tones.onTeal,
                              )
                            : null,
                        icon: Icon(icon),
                        tooltip: t('marks.$tool'),
                        onPressed: () => setState(() => _tool = tool),
                      ),
                    for (final (n, color) in _colors.indexed)
                      IconButton(
                        isSelected: _ink == color,
                        tooltip: t('marks.color_${n + 1}'),
                        onPressed: () => setState(() => _ink = color),
                        icon: Container(
                          width: 26,
                          height: 26,
                          decoration: BoxDecoration(
                            color: _color(color),
                            shape: BoxShape.circle,
                            border: Border.all(
                              color: _ink == color ? context.tones.ink : context.tones.edge,
                              width: _ink == color ? 3 : 1,
                            ),
                          ),
                        ),
                      ),
                    IconButton(
                      icon: const Icon(Icons.undo),
                      tooltip: t('marks.undo'),
                      onPressed: _shapes.isEmpty
                          ? null
                          : () => setState(() {
                              _shapes.removeLast();
                              _changed = true;
                            }),
                    ),
                  ],
                ),
                if (_tool == 'text')
                  TextField(
                    controller: _words,
                    maxLength: 80,
                    decoration: InputDecoration(labelText: t('marks.words')),
                  ),
                ClipRRect(
                  borderRadius: BorderRadius.circular(12),
                  child: AspectRatio(
                    aspectRatio: image.width / image.height,
                    child: LayoutBuilder(
                      builder: (context, box) => GestureDetector(
                        // Drawing wins over scrolling the page.
                        onVerticalDragStart: (touch) => _start(touch.localPosition, box.biggest),
                        onVerticalDragUpdate: (touch) => _move(touch.localPosition, box.biggest),
                        onVerticalDragEnd: (_) => _end(),
                        onHorizontalDragStart: (touch) => _start(touch.localPosition, box.biggest),
                        onHorizontalDragUpdate: (touch) => _move(touch.localPosition, box.biggest),
                        onHorizontalDragEnd: (_) => _end(),
                        onTapUp: (touch) {
                          final words = _words.text.trim();
                          if (_tool == 'text' && words.isNotEmpty) {
                            setState(() {
                              _shapes.add({
                                'tool': 'text',
                                'color': _ink,
                                'points': [_place(touch.localPosition, box.biggest)],
                                'text': words,
                              });
                              _changed = true;
                            });
                          }
                        },
                        child: Semantics(
                          label: t('marks.sheet'),
                          child: CustomPaint(
                            foregroundPainter: Marks([..._shapes, ?_now]),
                            child: RawImage(image: image, fit: BoxFit.fill),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
                Text(t('marks.note'), style: context.styles.bodySmall),
                if (widget.photo.marked)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Doing(
                      label: t('marks.remove'),
                      look: Look.danger,
                      icon: Icons.delete_outline,
                      work: () async => _done(await Site.read(context).client.unmarkPhoto(widget.photo.id), null),
                    ),
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

Uint8List _jpeg((ByteBuffer, int, int) about) => pictures.encodeJpg(
  pictures.Image.fromBytes(width: about.$2, height: about.$3, bytes: about.$1, numChannels: 4),
  quality: 85,
);

/// What is drawn on a copy of a photo. Places are parts of its width and height, so they fit any size.
class Marks extends CustomPainter {
  const Marks(this.shapes);

  final List<Json> shapes;

  @override
  void paint(Canvas canvas, Size size) {
    final line = max(size.width > 1000 ? 3.0 : 1.5, size.width / 220);
    for (final shape in shapes) {
      final at = [
        for (final point in (shape['points'] as List).cast<List<Object?>>())
          Offset((point[0]! as num) * size.width, (point[1]! as num) * size.height),
      ];
      final color = _color(shape['color'] as String);
      final (first, last) = (at.first, at.last);
      if (shape['tool'] == 'text') {
        final letters = max(size.width > 1000 ? 16.0 : 8.0, size.width / 28);
        final edge = const {'#ffffff', '#ffd400'}.contains(shape['color']) ? Colors.black : Colors.white;
        for (final paint in [
          Paint()
            ..color = edge
            ..style = PaintingStyle.stroke
            ..strokeWidth = letters / 5
            ..strokeJoin = StrokeJoin.round,
          Paint()..color = color,
        ]) {
          final words = TextPainter(
            text: TextSpan(
              text: shape['text'] as String? ?? '',
              style: TextStyle(
                fontFamily: 'packages/sitelog_core/NotoSansBengali',
                fontSize: letters,
                fontWeight: FontWeight.w700,
                foreground: paint,
              ),
            ),
            textDirection: TextDirection.ltr,
          )..layout();
          words.paint(canvas, first.translate(0, -words.height / 2));
        }
        continue;
      }
      final path = Path();
      if (shape['tool'] == 'pen') {
        path.moveTo(first.dx, first.dy);
        for (final place in at.skip(1)) {
          path.lineTo(place.dx, place.dy);
        }
      } else if (shape['tool'] == 'circle') {
        path.addOval(Rect.fromPoints(first, last));
      } else {
        final turn = (last - first).direction, head = line * 5;
        path
          ..moveTo(first.dx, first.dy)
          ..lineTo(last.dx, last.dy);
        for (final side in const [-0.5, 0.5]) {
          path
            ..moveTo(last.dx, last.dy)
            ..lineTo(last.dx - head * cos(turn + side), last.dy - head * sin(turn + side));
        }
      }
      // A dark edge keeps the line readable on a bright and on a dark photo.
      for (final (ink, width) in [(Colors.black45, line * 1.8), (color, line)]) {
        canvas.drawPath(
          path,
          Paint()
            ..color = ink
            ..style = PaintingStyle.stroke
            ..strokeWidth = width
            ..strokeCap = StrokeCap.round
            ..strokeJoin = StrokeJoin.round,
        );
      }
    }
  }

  @override
  bool shouldRepaint(Marks old) => true;
}
