import 'dart:io';
import 'dart:typed_data';

import 'base.dart';
import 'form.dart';
import 'works/marks.dart';

/// Files of the server that were seen once stay on the phone, so they are there without a network too.
class Kept {
  static final Map<String, Future<File>> _coming = {};

  static File? here(Site site, Photo photo, {bool thumb = false}) => [
    'kept/${photo.id}.jpg',
    if (thumb) 'kept/${photo.id}.small.jpg',
  ].map(site.store.file).where((file) => file.existsSync()).firstOrNull;

  static Future<File> photo(Site site, Photo photo, {bool thumb = false}) async =>
      here(site, photo, thumb: thumb) ??
      await _fetch(
        site,
        'kept/${photo.id}${thumb ? '.small' : ''}.jpg',
        () => site.client.photoFile(photo.id, size: thumb ? 'thumb' : null),
      );

  static Future<File> voice(Site site, String id) async {
    for (final end in ['aac', 'mp3']) {
      final file = site.store.file('kept/$id.$end');
      if (file.existsSync()) {
        return file;
      }
    }
    final file = await _fetch(site, 'kept/$id.sound', () => site.client.voiceFile(id));
    // iPhones look at the name to know what it is. The web app records MP3, the phones AAC.
    final head = await file.openRead(0, 2).expand((part) => part).toList();
    return file.rename(site.store.file('kept/$id.${head[1] & 0xf6 == 0xf0 ? 'aac' : 'mp3'}').path);
  }

  static Future<File> _fetch(Site site, String path, Future<List<int>> Function() load) => _coming[path] ??= () async {
    try {
      final file = site.store.file(path);
      // Written beside it first, so half a file is never taken for a whole one.
      final part = await File('${file.path}.part').writeAsBytes(await load());
      return await part.rename(file.path);
    } finally {
      _coming.remove(path)?.ignore();
    }
  }();
}

class Picture extends StatefulWidget {
  const Picture(this.photo, {this.thumb = false, this.label, super.key});

  final Photo photo;
  final bool thumb;
  final String? label;

  @override
  State<Picture> createState() => _PictureState();
}

class _PictureState extends State<Picture> {
  File? _file;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    final site = Site.read(context);
    _file = Kept.here(site, widget.photo, thumb: widget.thumb);
    if (_file == null) {
      _load(site);
    }
  }

  Future<void> _load(Site site) async {
    try {
      final file = await Kept.photo(site, widget.photo, thumb: widget.thumb);
      if (mounted) {
        setState(() => _file = file);
      }
    } on Exception {
      if (mounted) {
        setState(() => _failed = true);
      }
    }
  }

  @override
  Widget build(BuildContext context) => _file == null
      ? ColoredBox(
          color: context.tones.sunk,
          child: Center(
            child: _failed
                ? IconButton(
                    icon: const Icon(Icons.refresh),
                    tooltip: context.t('common.try_again'),
                    onPressed: () {
                      setState(() => _failed = false);
                      _load(Site.read(context));
                    },
                  )
                : Icon(Icons.image_outlined, color: context.tones.edge),
          ),
        )
      : Image.file(
          _file!,
          fit: widget.thumb ? BoxFit.cover : BoxFit.contain,
          cacheWidth: widget.thumb ? 500 : null,
          semanticLabel: widget.label,
          excludeFromSemantics: widget.label == null,
        );
}

/// The photo with what somebody drew on it. The copy on the phone is shown until the newest one is here.
class MarkedPicture extends StatefulWidget {
  const MarkedPicture(this.photo, {this.label, super.key});

  final Photo photo;
  final String? label;

  @override
  State<MarkedPicture> createState() => _MarkedPictureState();
}

class _MarkedPictureState extends State<MarkedPicture> {
  late final File _file = Site.read(context).store.file('kept/${widget.photo.id}.marked.jpg');
  Uint8List? _bytes;

  @override
  void initState() {
    super.initState();
    _bytes = _file.existsSync() ? _file.readAsBytesSync() : null;
    _load();
  }

  Future<void> _load() async {
    try {
      final bytes = await Site.read(context).client.markedPhoto(widget.photo.id);
      _file.writeAsBytesSync(bytes);
      if (mounted) {
        setState(() => _bytes = bytes);
      }
    } on Exception {
      // The copy, or the photo without marks, stays.
    }
  }

  @override
  Widget build(BuildContext context) => _bytes == null
      ? Picture(widget.photo, label: widget.label)
      : Image.memory(_bytes!, fit: BoxFit.contain, gaplessPlayback: true, semanticLabel: widget.label);
}

String? captionOf(Texts t, Photo photo) =>
    t.isBangla ? photo.captionBn ?? photo.captionEn : photo.captionEn ?? photo.captionBn;

class Photos extends StatelessWidget {
  const Photos(this.log, {required this.editable, super.key});

  final Log log;
  final bool editable;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return LayoutBuilder(
      builder: (context, box) {
        final wide = (box.maxWidth - 12) / (box.maxWidth > 560 ? 3 : 2) - (box.maxWidth > 560 ? 4 : 0);
        return Wrap(
          spacing: 12,
          runSpacing: 12,
          children: [
            for (final (n, photo) in log.photos.indexed)
              SizedBox(
                width: wide,
                child: Sheet(
                  children: [
                    Ink(
                      color: photo.needsCheck ? context.tones.gapWash : null,
                      child: InkWell(
                        onTap: () => go(context, PhotoScreen(log.id, photo.id, editable: editable)),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            AspectRatio(
                              aspectRatio: 4 / 3,
                              child: Opacity(
                                opacity: photo.includeInReport ? 1 : 0.45,
                                child: Picture(photo, thumb: true),
                              ),
                            ),
                            Padding(
                              padding: const EdgeInsets.all(12),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                spacing: 4,
                                children: [
                                  Text(
                                    captionOf(t, photo) ?? t('photo.no_caption', {'n': n + 1}),
                                    maxLines: 3,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                  if (photo.needsCheck)
                                    Text(
                                      t('log.check'),
                                      style: TextStyle(color: context.tones.gap, fontWeight: FontWeight.w500),
                                    ),
                                  if (!photo.includeInReport) Tag(t('photo.left_out')),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
          ],
        );
      },
    );
  }
}

class PhotoScreen extends StatefulWidget {
  const PhotoScreen(this.log, this.photo, {required this.editable, super.key});

  final String log;
  final String photo;
  final bool editable;

  @override
  State<PhotoScreen> createState() => _PhotoScreenState();
}

class _PhotoScreenState extends State<PhotoScreen> {
  /// How often the marks were changed here.
  int _drawn = 0;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, work = site.work;
    final log = site.store.log(widget.log);
    final photos = log?.photos ?? const <Photo>[];
    final at = photos.indexWhere((one) => one.id == widget.photo);
    if (log == null || at < 0) {
      return Screen(title: t('capture.photos'), children: [Notice(t('app.photo_gone'))]);
    }
    final photo = photos[at];
    final title = t('capture.photo_n', {'n': at + 1});
    void move(int by) {
      final ids = [for (final one in photos) one.id];
      work.orderMedia(
        log,
        'photos',
        [...ids]
          ..removeAt(at)
          ..insert(at + by, photo.id),
      );
    }

    final picture = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [
        Semantics(
          button: true,
          label: t('photo.full'),
          child: GestureDetector(
            onTap: () => go(
              context,
              Scaffold(
                backgroundColor: Colors.black,
                appBar: AppBar(
                  backgroundColor: Colors.black,
                  foregroundColor: Colors.white,
                  title: Text(title, style: const TextStyle(color: Colors.white)),
                ),
                body: InteractiveViewer(
                  maxScale: 6,
                  child: Center(
                    child: photo.marked
                        ? MarkedPicture(photo, label: captionOf(t, photo) ?? title)
                        : Picture(photo, label: captionOf(t, photo) ?? title),
                  ),
                ),
              ),
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(14),
              child: AspectRatio(
                aspectRatio: (photo.width / photo.height).clamp(0.8, 2),
                child: photo.marked
                    ? MarkedPicture(photo, key: ValueKey(_drawn), label: captionOf(t, photo) ?? title)
                    : Picture(photo, label: captionOf(t, photo) ?? title),
              ),
            ),
          ),
        ),
        if (site.writes && site.works.has('marks'))
          Press(
            t(photo.marked ? 'marks.change' : 'marks.start'),
            icon: Icons.draw_outlined,
            onPressed: () async {
              if (await go<Photo>(context, MarksScreen(photo)) != null && mounted) {
                setState(() => _drawn++);
              }
            },
          ),
        if (photo.takenAt != null)
          Text(
            t(photo.takenFrom == 'upload' ? 'photo.uploaded' : 'photo.taken', {'time': t.time(photo.takenAt!)}),
            style: context.styles.bodySmall,
          ),
      ],
    );
    if (!widget.editable) {
      return Screen(
        title: title,
        children: [
          picture,
          const SizedBox(height: 12),
          if (captionOf(t, photo) case final String caption) Text(caption),
        ],
      );
    }
    return FormPage(
      title: title,
      above: picture,
      values: photo.json,
      fields: [
        Field('caption_${log.language}', t('photo.caption'), kind: Input.area, optional: true, max: 500),
        Field(
          'category',
          t('photo.category'),
          kind: Input.choice,
          optional: true,
          options: choices(t, 'photo_categories', site.store.config?.photoCategories ?? const []),
        ),
        Field(
          'related_section',
          t('photo.section'),
          kind: Input.choice,
          optional: true,
          options: choices(t, 'sections', sections),
        ),
        Field('include_in_report', t('photo.include'), kind: Input.check),
      ],
      below: (context, close) => Wrap(
        spacing: 8,
        children: [
          Press(t('log.up'), look: Look.quiet, icon: Icons.arrow_upward, onPressed: at > 0 ? () => move(-1) : null),
          Press(
            t('log.down'),
            look: Look.quiet,
            icon: Icons.arrow_downward,
            onPressed: at < photos.length - 1 ? () => move(1) : null,
          ),
          Press(
            t('photo.delete'),
            look: Look.danger,
            icon: Icons.delete_outline,
            onPressed: () async {
              if (await ask(context, title: t('photo.delete_sure'), yes: t('common.yes_delete'), danger: true)) {
                close();
                work.deletePhoto(log, photo);
              }
            },
          ),
        ],
      ),
      onSend: (values) async => work.editPhoto(log, photo, values),
    );
  }
}

/// Plays the part of a recording that a row was written from.
class Hear extends StatefulWidget {
  const Hear(this.log, this.source, {required this.title, super.key});

  final Log log;
  final Json source;
  final String title;

  @override
  State<Hear> createState() => _HearState();
}

class _HearState extends State<Hear> {
  bool _plays = false;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final source = ItemSource(widget.source);
    final voice = widget.log.voiceNotes
        .where((one) => source.type == 'voice' && one.id == source.id && one.hasAudio)
        .firstOrNull;
    if (voice == null || source.startMs == null) {
      return const SizedBox.shrink();
    }
    return IconButton(
      icon: Icon(_plays ? Icons.stop : Icons.play_arrow),
      tooltip: t(_plays ? 'log.stop_sound' : 'log.hear', {'what': widget.title}),
      onPressed: () async {
        if (_plays) {
          return Site.read(context).phone.sound.stop();
        }
        setState(() => _plays = true);
        await playVoice(context, voice.id, from: source.startMs!, to: source.endMs);
        if (mounted) {
          setState(() => _plays = false);
        }
      },
    );
  }
}

Future<void> playVoice(BuildContext context, String voice, {int from = 0, int? to}) async {
  final site = Site.read(context);
  try {
    final file = await Kept.voice(site, voice);
    await site.phone.sound.play(
      file,
      from: Duration(milliseconds: from),
      to: to == null ? null : Duration(milliseconds: to),
    );
  } on Exception {
    if (context.mounted) {
      say(context, site.texts('voice.play_failed'));
    }
  }
}

class Voices extends StatefulWidget {
  const Voices(this.log, {required this.editable, super.key});

  final Log log;
  final bool editable;

  @override
  State<Voices> createState() => _VoicesState();
}

class _VoicesState extends State<Voices> {
  String? _playing;

  Future<void> _play(String key, String voice, {int from = 0, int? to}) async {
    if (_playing == key) {
      return Site.read(context).phone.sound.stop();
    }
    setState(() => _playing = key);
    await playVoice(context, voice, from: from, to: to);
    if (mounted && _playing == key) {
      setState(() => _playing = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, work = Site.read(context).work;
    return Sheet(
      children: [
        for (final (n, voice) in widget.log.voiceNotes.indexed)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 6, 8, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        '${t('capture.voice_n', {'n': n + 1})} (${t.clock(voice.durationMs)})',
                        style: context.styles.titleSmall,
                      ),
                    ),
                    if (voice.hasAudio)
                      IconButton(
                        icon: Icon(_playing == voice.id ? Icons.stop : Icons.play_arrow),
                        tooltip: t(_playing == voice.id ? 'voice.stop' : 'voice.play'),
                        onPressed: () => _play(voice.id, voice.id),
                      ),
                    if (widget.editable)
                      IconButton(
                        icon: const Icon(Icons.edit_outlined),
                        tooltip: t('voice.edit'),
                        onPressed: () => go(context, _WordsForm(widget.log, voice, work)),
                      ),
                  ],
                ),
                if (voice.segments.isNotEmpty && !voice.transcriptEdited)
                  for (final (m, part) in voice.segments.indexed)
                    InkWell(
                      borderRadius: BorderRadius.circular(8),
                      onTap: voice.hasAudio
                          ? () => _play('${voice.id}$m', voice.id, from: part.startMs, to: part.endMs)
                          : null,
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(minHeight: 48),
                        child: Row(
                          spacing: 12,
                          children: [
                            Semantics(
                              label: voice.hasAudio ? t('voice.play_from', {'time': t.clock(part.startMs)}) : null,
                              child: Text(
                                t.clock(part.startMs),
                                style: TextStyle(
                                  color: context.tones.teal,
                                  fontWeight: _playing == '${voice.id}$m' ? FontWeight.w700 : FontWeight.w500,
                                ),
                              ),
                            ),
                            Expanded(child: Text(part.text)),
                          ],
                        ),
                      ),
                    )
                else
                  Text(
                    voice.transcript ?? t('voice.not_heard'),
                    style: voice.transcript == null ? TextStyle(color: context.tones.soft) : null,
                  ),
                if (!voice.hasAudio) Text(t('voice.audio_gone'), style: context.styles.bodySmall),
              ],
            ),
          ),
      ],
    );
  }
}

class _WordsForm extends StatelessWidget {
  const _WordsForm(this.log, this.voice, this.work);

  final Log log;
  final VoiceNote voice;
  final Work work;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return FormPage(
      title: t('voice.edit'),
      values: {'transcript': voice.transcript},
      fields: [
        Field(
          'transcript',
          t('voice.words'),
          kind: Input.area,
          max: 20000,
          hint: Site.read(context).hears ? t('voice.edit_hint') : null,
        ),
      ],
      below: (context, close) => Align(
        alignment: AlignmentDirectional.centerStart,
        child: Press(
          t('voice.delete'),
          look: Look.danger,
          icon: Icons.delete_outline,
          onPressed: () async {
            if (await ask(context, title: t('voice.delete_sure'), yes: t('common.yes_delete'), danger: true)) {
              close();
              work.deleteVoice(log, voice);
            }
          },
        ),
      ),
      onSend: (values) async => work.editWords(log, voice, values['transcript'] as String),
    );
  }
}
