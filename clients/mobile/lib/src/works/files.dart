import 'dart:io';
import 'dart:typed_data';
import 'dart:ui' as ui;

import '../base.dart';
import '../report.dart';
import 'pieces.dart';

/// Asks where the files come from: the camera, the gallery or the files of the phone.
Future<List<Attachment>> gather(BuildContext context) async {
  final t = Site.read(context).texts, phone = Site.read(context).phone;
  hideKeyboard();
  final from = await showModalBottomSheet<int>(
    context: context,
    showDragHandle: true,
    builder: (context) => SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final (n, (icon, name)) in [
            (Icons.photo_camera_outlined, t('app.take_photo')),
            (Icons.photo_library_outlined, t('app.gallery')),
            (Icons.attach_file, t('app.files')),
          ].indexed)
            ListTile(leading: Icon(icon), title: Text(name), onTap: () => Navigator.pop(context, n)),
        ],
      ),
    ),
  );
  return switch (from) {
    0 => pictures(await phone.takePhoto()),
    1 => pictures(await phone.choosePhotos(10)),
    2 => phone.chooseFiles(),
    _ => const [],
  };
}

Future<List<Attachment>> pictures(List<File> files) async => [
  for (final (n, one) in files.indexed) Attachment('photo-${n + 1}.${_end(one.path)}', await one.readAsBytes()),
];

String _end(String path) {
  final end = path.split('.').last.toLowerCase();
  return const {'png', 'webp'}.contains(end) ? end : 'jpg';
}

/// Opens a file of a record: a PDF or a picture here, everything else in another app.
Future<void> openFileOf(BuildContext context, RecordFile file) async {
  final site = Site.read(context);
  final kept = await keptFile(
    site,
    '${file.id}.${file.name.split('.').last.toLowerCase()}',
    () => site.client.recordFile(file.id),
  );
  if (context.mounted) {
    await showFile(context, kept, file.name);
  }
}

Future<void> showFile(BuildContext context, File file, String name) async {
  final end = name.split('.').last.toLowerCase();
  if (end == 'pdf') {
    await go(context, PdfScreen(file, name));
  } else if (const {'jpg', 'jpeg', 'png', 'webp'}.contains(end)) {
    await go(context, LargePicture(file, name));
  } else {
    await Site.read(context).phone.shareFile(file, name, placeOf(context));
  }
}

class LargePicture extends StatelessWidget {
  const LargePicture(this.file, this.name, {super.key});

  final File file;
  final String name;

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: Colors.black,
    appBar: AppBar(
      backgroundColor: Colors.black,
      foregroundColor: Colors.white,
      title: Text(name, style: const TextStyle(color: Colors.white, fontSize: 16)),
    ),
    body: InteractiveViewer(
      maxScale: 6,
      child: Center(child: Image.file(file, semanticLabel: name)),
    ),
  );
}

/// The picture of a file of a record, small.
class FilePicture extends StatefulWidget {
  const FilePicture(this.file, {super.key});

  final RecordFile file;

  @override
  State<FilePicture> createState() => _FilePictureState();
}

class _FilePictureState extends State<FilePicture> {
  File? _file;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final site = Site.read(context), one = widget.file;
    try {
      final file = await keptFile(
        site,
        '${one.id}.${one.name.split('.').last.toLowerCase()}',
        () => site.client.recordFile(one.id),
      );
      if (mounted) {
        setState(() => _file = file);
      }
    } on Exception {
      // Its name and the way to open it stay.
    }
  }

  @override
  Widget build(BuildContext context) => _file == null
      ? ColoredBox(
          color: context.tones.sunk,
          child: Center(child: Icon(Icons.image_outlined, color: context.tones.edge)),
        )
      : Image.file(_file!, fit: BoxFit.cover, cacheWidth: 500, excludeFromSemantics: true);
}

/// A person signs with a finger.
class SignaturePad extends StatefulWidget {
  const SignaturePad({required this.onSave, super.key});

  final Future<void> Function(Attachment file) onSave;

  @override
  State<SignaturePad> createState() => _SignaturePadState();
}

class _SignaturePadState extends State<SignaturePad> {
  // Places are parts of the pad, so they fit the picture that is made of them.
  final List<List<Offset>> _lines = [];
  static const _size = Size(900, 300);

  Future<Attachment> _picture() async {
    final recorder = ui.PictureRecorder();
    final pen = Canvas(recorder)..drawColor(Colors.white, BlendMode.src);
    _Ink(_lines).paint(pen, _size);
    final image = await recorder.endRecording().toImage(_size.width.toInt(), _size.height.toInt());
    final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
    image.dispose();
    return Attachment('signature.png', Uint8List.sublistView(bytes!));
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        Text(t('works.sign_here')),
        AspectRatio(
          aspectRatio: _size.aspectRatio,
          child: LayoutBuilder(
            builder: (context, box) {
              Offset at(Offset place) => Offset(place.dx / box.maxWidth, place.dy / box.maxHeight);
              return Semantics(
                label: t('works.signature'),
                child: GestureDetector(
                  // The page must not scroll while somebody signs.
                  onVerticalDragStart: (touch) => setState(() => _lines.add([at(touch.localPosition)])),
                  onVerticalDragUpdate: (touch) => setState(() => _lines.last.add(at(touch.localPosition))),
                  onHorizontalDragStart: (touch) => setState(() => _lines.add([at(touch.localPosition)])),
                  onHorizontalDragUpdate: (touch) => setState(() => _lines.last.add(at(touch.localPosition))),
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: context.tones.edge),
                    ),
                    child: ClipRect(
                      child: CustomPaint(painter: _Ink(_lines), size: Size.infinite),
                    ),
                  ),
                ),
              );
            },
          ),
        ),
        Wrap(
          spacing: 10,
          runSpacing: 10,
          children: [
            if (_lines.isEmpty)
              Press(t('works.sign_save'), look: Look.full, onPressed: null)
            else
              Doing(label: t('works.sign_save'), look: Look.full, work: () async => widget.onSave(await _picture())),
            Press(t('works.sign_again'), onPressed: _lines.isEmpty ? null : () => setState(_lines.clear)),
          ],
        ),
      ],
    );
  }
}

class _Ink extends CustomPainter {
  const _Ink(this.lines);

  final List<List<Offset>> lines;

  @override
  void paint(Canvas canvas, Size size) {
    final pen = Paint()
      ..color = const Color(0xff0b0d0c)
      ..style = PaintingStyle.stroke
      ..strokeWidth = size.width / 180
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;
    for (final line in lines) {
      final path = Path()..moveTo(line.first.dx * size.width, line.first.dy * size.height);
      for (final place in line.skip(1)) {
        path.lineTo(place.dx * size.width, place.dy * size.height);
      }
      canvas.drawPath(path, pen);
    }
  }

  @override
  bool shouldRepaint(_Ink old) => true;
}
