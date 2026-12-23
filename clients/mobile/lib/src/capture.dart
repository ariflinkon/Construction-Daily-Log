import 'dart:io';

import 'base.dart';
import 'form.dart';
import 'log.dart';
import 'today.dart';

/// A new log: speak, take photos, write. Everything is on the disk at once, so the app may end at any moment.
class CaptureScreen extends StatefulWidget {
  const CaptureScreen({this.capture, this.project, this.into, super.key});

  /// One that was not finished.
  final String? capture;
  final String? project;

  /// More recordings and photos for a log that exists.
  final String? into;

  @override
  State<CaptureScreen> createState() => _CaptureScreenState();
}

class _CaptureScreenState extends State<CaptureScreen> {
  late final Site _site = Site.read(context);
  late final Json _draft;
  final _note = TextEditingController();
  bool _saved = false, _done = false;

  /// Photos that are being copied. The log waits for them.
  Future<void> _keeping = Future.value();

  Store get _store => _site.store;
  String get _id => _draft['id'] as String;

  @override
  void initState() {
    super.initState();
    final kept = _store
        .captures()
        .where(
          (one) =>
              widget.capture != null ? one['id'] == widget.capture : widget.into != null && one['into'] == widget.into,
        )
        .firstOrNull;
    _saved = kept != null;
    final into = widget.into == null ? null : _store.log(widget.into!);
    _draft =
        kept ??
        {
          'id': newId(),
          'into': widget.into,
          'project': into?.project.id ?? likelyProject(_store, widget.project).id,
          'date': into?.date ?? dayOf(clock.now()),
          'shift': into?.shift ?? 'full_day',
          'note': '',
          'carry': false,
        };
    _note.text = _draft['note'] as String;
    _lost();
  }

  /// The photo that was being taken when Android ended the app.
  Future<void> _lost() async {
    final photos = await _site.phone.lostPhotos();
    if (photos.isNotEmpty && mounted) {
      await _keep(photos);
    }
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  void _change(Json values) {
    setState(() => _draft.addAll(values));
    if (_saved || (values['note'] as String? ?? '').trim().isNotEmpty) {
      _ensure();
    }
  }

  void _ensure() {
    _saved = true;
    _store.putCapture(_draft);
  }

  Future<void> _keep(List<File> photos) async {
    var unread = 0;
    for (final photo in photos) {
      final head = await photo.openRead(0, 4).expand((part) => part).toList();
      final jpeg = head.length > 2 && head[0] == 0xff && head[1] == 0xd8;
      final png = head.length > 3 && head[0] == 0x89 && head[1] == 0x50;
      if (!jpeg && !png) {
        unread++;
        continue;
      }
      _ensure();
      final id = newId();
      final path = 'media/$id.${jpeg ? 'jpg' : 'png'}';
      final copy = await photo.copy(_store.file(path).path);
      _store.addMedia(id: id, log: _id, kind: 'photo', path: path, at: clock.now(), bytes: await copy.length());
      await photo.delete().then((_) {}, onError: (Object _) {});
    }
    if (unread > 0 && mounted) {
      say(context, _site.texts('capture.unread_photo', {'name': _site.texts('capture.photos')}));
    }
  }

  Future<void> _photos(Future<List<File>> Function() take) async {
    try {
      await (_keeping = _keep(await take()));
    } on FileSystemException {
      _say('trouble.full');
    } on Exception {
      _say('app.camera_denied');
    }
  }

  void _say(String key) => mounted ? say(context, _site.texts(key)) : null;

  Future<void> _record() async {
    final t = _site.texts;
    if (!await _site.phone.mic.allowed(ask: false)) {
      // The system asks only once or twice, so the reason comes first.
      if (!mounted ||
          !await ask(context, title: t('app.mic_title'), text: t('app.mic_text'), yes: t('consent.go_on'))) {
        return;
      }
    }
    _ensure();
    await _site.recorder.start(_id, title: t('capture.recording'), text: t('app.recording_note'));
  }

  Future<bool> _agreed() async {
    if (_site.me?.user.aiConsent ?? false) {
      return true;
    }
    final agreed = await askConsent(context);
    if (agreed) {
      _site.work.agree(free: _site.me!.access.aiFree);
    }
    return agreed;
  }

  Future<void> _finish({String? into, bool process = false, bool write = false}) async {
    await _site.recorder.stop();
    await _keeping.catchError((Object _) {});
    if (!mounted || process && !await _agreed() || !mounted) {
      return;
    }
    _done = true;
    final log = _site.work.finish(
      _id,
      project: _store.project(_draft['project'] as String),
      into: into,
      date: _draft['date'] as String,
      shift: _draft['shift'] as String,
      note: _note.text,
      carry: _draft['carry'] == true,
      process: process,
      write: write,
    );
    if (widget.into != null) {
      Navigator.pop(context);
    } else {
      await Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => LogScreen(log)));
    }
  }

  void _byHand() {
    _done = true;
    final log = _site.work.createByHand(
      _store.project(_draft['project'] as String)!,
      date: _draft['date'] as String,
      shift: _draft['shift'] as String,
      carry: _draft['carry'] == true,
    );
    _store.removeCapture(_id);
    Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => LogScreen(log)));
  }

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final more = widget.into != null;
    final media = store.media(_id);
    final noted = _note.text.trim().isNotEmpty;
    final empty = media.isEmpty && !noted;
    final project = _draft['project'] as String, date = _draft['date'] as String;
    final there = more
        ? null
        : store.lines(project: project, day: date).where((log) => log.shift == _draft['shift']).firstOrNull;
    final open = there != null && const {'draft', 'review'}.contains(there.status);
    return ListenableBuilder(
      listenable: site.recorder,
      builder: (context, _) {
        final recorder = site.recorder;
        final mine = recorder.busy && recorder.capture == _id;
        final note = Section(
          child: Labelled(
            '${t('capture.note')} (${t('common.optional')})',
            TextField(
              controller: _note,
              minLines: 3,
              maxLines: 10,
              maxLength: 5000,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(
                hintText: t('capture.note_hint'),
                hintMaxLines: 4,
                counterText: '',
                helperText: site.hears ? null : t('capture.note_speak'),
                helperMaxLines: 4,
              ),
              onChanged: (text) => _change({'note': text}),
            ),
          ),
        );
        return PopScope(
          onPopInvokedWithResult: (popped, _) {
            if (popped) {
              // Going back ends the recording and keeps it.
              recorder.stop();
              if (!_done && _saved && store.media(_id).isEmpty && _note.text.trim().isEmpty && !mine) {
                store.removeCapture(_id);
              }
            }
          },
          child: Screen(
            title: t(
              !more
                  ? 'today.new_log'
                  : site.hears
                  ? 'log.add_media'
                  : 'log.add_photos',
            ),
            bottom: more || there != null
                ? Press(
                    t(more ? 'log.send_media' : 'outbox.add_to_existing'),
                    look: Look.full,
                    onPressed: (empty && !mine) || (there != null && !open)
                        ? null
                        : () => _finish(
                            into: widget.into ?? there!.id,
                            process: !more && site.reads(media: media.isNotEmpty || mine, note: noted),
                          ),
                  )
                : _Finish(
                    ai: site.ai,
                    ready: site.reads(media: media.isNotEmpty || mine, note: noted),
                    next: t('capture.what_next', {'date': t.day(date)}),
                    onFinish: () => _finish(process: true),
                    onByHand: site.hears && (!empty || mine) ? null : () => empty ? _byHand() : _finish(write: true),
                  ),
            children: [
              if (!more) ...[
                Labelled(
                  t('field.project'),
                  Pick(
                    value: project,
                    options: projectChoices(t, store),
                    onChanged: (value) => _change({'project': value}),
                  ),
                ),
                const SizedBox(height: 14),
                Labelled(t('field.date'), DateField(value: date, onChanged: (value) => _change({'date': value}))),
                const SizedBox(height: 14),
                Labelled.group(
                  t('field.shift'),
                  Segments(
                    value: _draft['shift'] as String,
                    options: choices(t, 'shifts', store.config?.shifts ?? const ['full_day']),
                    onChanged: (value) => _change({'shift': value}),
                  ),
                ),
                const SizedBox(height: 20),
                if (there != null)
                  Notice(
                    t(open ? 'app.log_there' : 'app.log_there_closed', {'date': t.day(date)}),
                    tone: Tone.gap,
                    actions: [Press(t('log.open_existing'), onPressed: () => go(context, LogScreen(there.id)))],
                  ),
                if (there == null)
                  _Yesterday(
                    project: project,
                    date: date,
                    carry: _draft['carry'] == true,
                    onCarry: (carry) => _change({'carry': carry}),
                  ),
              ],
              if (!site.hears) note,
              if (site.hears || mine) RecordPad(recorder: recorder, mine: mine, onRecord: _record),
              if (media.any((one) => one.kind == 'voice' && one.ready))
                Section(
                  title: t('capture.voice'),
                  child: LocalVoices([
                    for (final one in media)
                      if (one.kind == 'voice' && one.ready) one,
                  ]),
                ),
              _Photos(
                media: [
                  for (final one in media)
                    if (one.kind == 'photo') one,
                ],
                before: more ? store.log(widget.into!)?.photos.length ?? 0 : 0,
                onCamera: () => _photos(site.phone.takePhoto),
                onGallery: (limit) => _photos(() => site.phone.choosePhotos(limit)),
              ),
              if (site.hears) note,
              if (!empty) Text(t('capture.kept'), style: TextStyle(color: context.tones.good)),
            ],
          ),
        );
      },
    );
  }
}

/// How a new log goes on: the AI makes a draft, or the person types it.
class _Finish extends StatelessWidget {
  const _Finish({
    required this.ai,
    required this.ready,
    required this.next,
    required this.onFinish,
    required this.onByHand,
  });

  final String ai;

  /// There is something that the AI can read.
  final bool ready;
  final String next;
  final VoidCallback onFinish;
  final VoidCallback? onByHand;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (ai != 'none' && ready) ...[
          Press(t(ai == 'full' ? 'capture.finish' : 'capture.finish_note'), look: Look.full, onPressed: onFinish),
          Text(next, textAlign: TextAlign.center, style: context.styles.bodySmall),
        ] else if (ai != 'none')
          Text(
            t(ai == 'full' ? 'capture.empty' : 'capture.empty_note'),
            textAlign: TextAlign.center,
            style: TextStyle(color: context.tones.soft),
          ),
        if (onByHand != null)
          Press(t('capture.by_hand'), look: ai == 'none' ? Look.full : Look.quiet, onPressed: onByHand),
      ],
    );
  }
}

/// The big button, and while it records: how long, how loud, and that it works.
class RecordPad extends StatelessWidget {
  const RecordPad({required this.recorder, required this.mine, required this.onRecord, super.key});

  final Recorder recorder;
  final bool mine;
  final VoidCallback onRecord;

  @override
  Widget build(BuildContext context) {
    final t = context.t, tones = context.tones;
    final trouble = recorder.trouble;
    final paused = recorder.state == Take.paused;
    return Section(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (trouble != null)
            Notice(
              t(trouble == 'denied' ? 'app.mic_denied' : 'trouble.$trouble'),
              tone: Tone.stop,
              actions: [
                if (trouble == 'denied') Press(t('app.open_settings'), onPressed: Site.read(context).phone.settings),
              ],
            ),
          if (!mine) ...[
            Center(
              child: Semantics(
                container: true,
                button: true,
                enabled: !recorder.busy,
                label: t('capture.record'),
                excludeSemantics: true,
                onTap: recorder.busy ? null : onRecord,
                child: SizedBox.square(
                  dimension: 112,
                  child: FilledButton(
                    onPressed: recorder.busy ? null : onRecord,
                    style: FilledButton.styleFrom(
                      shape: const CircleBorder(),
                      padding: EdgeInsets.zero,
                      backgroundColor: Tones.lime,
                      foregroundColor: Tones.onLime,
                    ),
                    child: const Icon(Icons.mic, size: 52),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 10),
            ExcludeSemantics(
              child: Text(t('capture.record'), textAlign: TextAlign.center, style: context.styles.titleSmall),
            ),
            const SizedBox(height: 4),
            Text(
              t('capture.say'),
              textAlign: TextAlign.center,
              style: TextStyle(color: tones.soft),
            ),
          ] else
            Sheet(
              padding: const EdgeInsets.all(20),
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 14,
                  children: [
                    // Alone, or a screen reader would say the time every second.
                    Semantics(
                      container: true,
                      liveRegion: true,
                      child: Text(
                        t(switch (recorder.state) {
                          Take.starting => 'capture.starting',
                          Take.saving => 'capture.saving',
                          Take.paused => recorder.interrupted ? 'app.interrupted' : 'capture.paused',
                          _ => 'capture.recording',
                        }),
                        textAlign: TextAlign.center,
                        style: context.styles.titleSmall,
                      ),
                    ),
                    Semantics(
                      container: true,
                      child: Text(
                        t.clock(recorder.ms),
                        textAlign: TextAlign.center,
                        style: context.styles.headlineMedium!.copyWith(
                          fontSize: 44,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                    ),
                    ExcludeSemantics(
                      child: LinearProgressIndicator(
                        value: recorder.level,
                        minHeight: 10,
                        borderRadius: BorderRadius.circular(5),
                        backgroundColor: tones.sunk,
                      ),
                    ),
                    Wrap(
                      alignment: WrapAlignment.center,
                      spacing: 12,
                      runSpacing: 12,
                      children: [
                        Press(
                          t(paused ? 'capture.go_on' : 'capture.pause'),
                          icon: paused ? Icons.mic : Icons.pause,
                          onPressed: recorder.state == Take.starting || recorder.state == Take.saving
                              ? null
                              : paused
                              ? recorder.resume
                              : recorder.pause,
                        ),
                        Press(
                          t('capture.stop'),
                          icon: Icons.stop,
                          look: Look.full,
                          onPressed: recorder.state == Take.saving ? null : recorder.stop,
                        ),
                      ],
                    ),
                    Text(t('app.lock_ok'), textAlign: TextAlign.center, style: context.styles.bodySmall),
                  ],
                ),
              ],
            ),
        ],
      ),
    );
  }
}

/// Recordings that are still on this phone.
class LocalVoices extends StatefulWidget {
  const LocalVoices(this.media, {this.mayDelete = true, super.key});

  final List<Media> media;
  final bool mayDelete;

  @override
  State<LocalVoices> createState() => _LocalVoicesState();
}

class _LocalVoicesState extends State<LocalVoices> {
  String? _playing;

  Future<void> _play(Media one) async {
    final site = Site.read(context);
    if (_playing == one.id) {
      return site.phone.sound.stop();
    }
    setState(() => _playing = one.id);
    try {
      await site.phone.sound.play(site.store.file(one.path));
    } on Exception {
      if (mounted) {
        say(context, site.texts('voice.play_failed'));
      }
    } finally {
      if (mounted && _playing == one.id) {
        setState(() => _playing = null);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    return Sheet(
      children: [
        for (final (n, one) in widget.media.indexed)
          ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 8),
            leading: IconButton(
              icon: Icon(_playing == one.id ? Icons.stop : Icons.play_arrow),
              tooltip: t(_playing == one.id ? 'voice.stop' : 'voice.play'),
              onPressed: () => _play(one),
            ),
            title: Text(t('capture.voice_n', {'n': n + 1})),
            subtitle: Text(t.clock(one.ms)),
            trailing: !widget.mayDelete
                ? null
                : IconButton(
                    icon: const Icon(Icons.delete_outline),
                    tooltip: t('capture.delete_voice', {'n': n + 1}),
                    onPressed: () async {
                      final store = Site.read(context).store;
                      if (await ask(
                        context,
                        title: t('voice.delete_sure'),
                        yes: t('common.yes_delete'),
                        danger: true,
                      )) {
                        store.removeMedia(one.id);
                      }
                    },
                  ),
          ),
      ],
    );
  }
}

class _Photos extends StatelessWidget {
  const _Photos({required this.media, required this.before, required this.onCamera, required this.onGallery});

  final List<Media> media;

  /// How many the log has already.
  final int before;
  final VoidCallback onCamera;
  final ValueChanged<int> onGallery;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final limit = site.me?.access.photosPerLog;
    final room = limit == null ? 30 : limit - before - media.length;
    return Section(
      title: t('capture.photos'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (media.isNotEmpty) LocalPhotos(media),
          if (room > 0)
            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                Press(t('capture.camera'), icon: Icons.photo_camera_outlined, onPressed: onCamera),
                Press(t('capture.gallery'), icon: Icons.photo_library_outlined, onPressed: () => onGallery(room)),
              ],
            )
          else
            Text(t('capture.photos_full', {'limit': limit!}), style: TextStyle(color: context.tones.gap)),
        ],
      ),
    );
  }
}

class LocalPhotos extends StatelessWidget {
  const LocalPhotos(this.media, {this.mayChange = true, super.key});

  final List<Media> media;
  final bool mayChange;

  @override
  Widget build(BuildContext context) {
    final store = Site.read(context).store, t = context.t;
    final ids = [for (final one in media) one.id];
    void move(int from, int to) => store.orderMedia(
      [...ids]
        ..removeAt(from)
        ..insert(to, ids[from]),
    );
    return GridView.extent(
      maxCrossAxisExtent: 200,
      mainAxisSpacing: 10,
      crossAxisSpacing: 10,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.zero,
      children: [
        for (final (n, one) in media.indexed)
          ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: Stack(
              fit: StackFit.expand,
              children: [
                Image.file(
                  store.file(one.path),
                  fit: BoxFit.cover,
                  cacheWidth: 500,
                  semanticLabel: t('capture.photo_n', {'n': n + 1}),
                ),
                if (mayChange)
                  Align(
                    alignment: Alignment.bottomCenter,
                    child: ColoredBox(
                      color: context.tones.sheet.withValues(alpha: 0.92),
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          if (n > 0)
                            IconButton(
                              icon: const Icon(Icons.arrow_back),
                              tooltip: t('capture.photo_up', {'n': n + 1}),
                              onPressed: () => move(n, n - 1),
                            ),
                          IconButton(
                            icon: const Icon(Icons.delete_outline),
                            tooltip: t('capture.delete_photo', {'n': n + 1}),
                            onPressed: () async {
                              if (await ask(
                                context,
                                title: t('photo.delete_sure'),
                                yes: t('common.yes_delete'),
                                danger: true,
                              )) {
                                store.removeMedia(one.id);
                              }
                            },
                          ),
                          if (n < media.length - 1)
                            IconButton(
                              icon: const Icon(Icons.arrow_forward),
                              tooltip: t('capture.photo_down', {'n': n + 1}),
                              onPressed: () => move(n, n + 1),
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
  }
}

/// What was planned for today, and the offer to start from yesterday's people and machines. Read from this phone.
class _Yesterday extends StatelessWidget {
  const _Yesterday({required this.project, required this.date, required this.carry, required this.onCarry});

  final String project;
  final String date;
  final bool carry;
  final ValueChanged<bool> onCarry;

  @override
  Widget build(BuildContext context) {
    final before = Site.of(context).store.before(project, date), t = context.t;
    if (before == null) {
      return const SizedBox.shrink();
    }
    final items = before.items;
    final issues = [
      for (final issue in items.issues)
        if (issue.data.resolved != true) issue,
    ];
    final rows = items.manpower.length + items.equipment.length + issues.length;
    if (rows + items.nextDay.length == 0) {
      return const SizedBox.shrink();
    }
    final people = items.manpower.fold<num>(0, (sum, row) => sum + (row.data.count ?? 0));
    return Padding(
      padding: const EdgeInsets.only(bottom: 24),
      child: DecoratedBox(
        decoration: BoxDecoration(color: context.tones.noteWash, borderRadius: BorderRadius.circular(16)),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              Semantics(
                header: true,
                child: Text(t('yesterday.title', {'date': t.day(before.date)}), style: context.styles.titleSmall),
              ),
              if (items.nextDay.isNotEmpty) ...[
                Text(t('yesterday.plan'), style: TextStyle(color: context.tones.soft)),
                for (final row in items.nextDay) Text('• ${row.data.plan}'),
              ],
              if (rows > 0)
                Material(
                  type: MaterialType.transparency,
                  child: CheckboxListTile(
                    contentPadding: EdgeInsets.zero,
                    controlAffinity: ListTileControlAffinity.leading,
                    value: carry,
                    onChanged: (value) => onCarry(value ?? false),
                    title: Text(t('yesterday.carry'), style: context.styles.bodyMedium),
                    subtitle: Text(
                      t('yesterday.counts', {
                        'people': t.amount(people),
                        'machines': items.equipment.length,
                        'issues': issues.length,
                      }),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Asked once, before the first recording, photo or note goes to the AI service.
Future<bool> askConsent(BuildContext context) async {
  final free = Site.read(context).me?.access.aiFree ?? false;
  var agreed = false;
  return await showDialog<bool>(
        context: context,
        builder: (context) => StatefulBuilder(
          builder: (context, change) {
            final t = context.t;
            return AlertDialog(
              scrollable: true,
              title: Text(t('consent.title')),
              content: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  Text(t(free ? 'consent.free' : 'consent.what')),
                  Text(t('consent.promise')),
                  CheckboxListTile(
                    contentPadding: EdgeInsets.zero,
                    controlAffinity: ListTileControlAffinity.leading,
                    title: Text(t('consent.agree')),
                    value: agreed,
                    onChanged: (value) => change(() => agreed = value ?? false),
                  ),
                ],
              ),
              actions: [
                TextButton(onPressed: () => Navigator.pop(context, false), child: Text(t('common.cancel'))),
                FilledButton(
                  onPressed: agreed ? () => Navigator.pop(context, true) : null,
                  child: Text(t('consent.go_on')),
                ),
              ],
            );
          },
        ),
      ) ??
      false;
}
