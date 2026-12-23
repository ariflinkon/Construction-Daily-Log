import 'base.dart';
import 'capture.dart';
import 'conflict.dart';
import 'form.dart';
import 'media.dart';
import 'report.dart';
import 'rows.dart';
import 'today.dart';
import 'works/known.dart';

class LogScreen extends StatelessWidget {
  const LogScreen(this.id, {super.key});

  final String id;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final log = store.log(id);
    if (log == null) {
      // Deleted here or by somebody else, or its recordings went into another log.
      return Screen(title: t('app.log_gone'), children: [Notice(t('app.log_gone_text'))]);
    }
    final line = LogLine(log.json);
    final waiting = store.changes(id);
    final local = store.media(id);
    final server = store.serverLog(id) != null;
    final config = store.config;
    final material =
        log.voiceNotes.isNotEmpty || log.photos.isNotEmpty || local.isNotEmpty || (log.captureNotes ?? '').isNotEmpty;
    final readable = site.reads(
      media: log.voiceNotes.isNotEmpty || log.photos.isNotEmpty || local.isNotEmpty,
      note: (log.captureNotes ?? '').isNotEmpty,
    );
    final writes = site.writes;
    final open = const {'draft', 'review'}.contains(log.status);
    final editable = writes && log.status == 'review' && config != null;
    final sendsMaterial = waiting.any((change) => const {'upload', 'process'}.contains(change.kind));
    final unchecked = _unchecked(log);
    final rows = [for (final list in (log.json['items'] as Json).values) ...(list as List)];
    final name = t.project(log.project.nameBn, log.project.nameEn);
    final summary = t.isBangla ? log.summaryBn ?? log.summaryEn : log.summaryEn ?? log.summaryBn;
    final fresh = log.status == 'draft' && sendsMaterial;

    Future<void> process() async {
      if (rows.isNotEmpty &&
          !await ask(context, title: t('log.ai_again'), text: t('log.ai_again_text'), yes: t('log.ai_again'))) {
        return;
      }
      if (!(site.me?.user.aiConsent ?? false)) {
        if (!context.mounted || !await askConsent(context)) {
          return;
        }
        site.work.agree(free: site.me!.access.aiFree);
      }
      store.setFact('note:$id', null);
      site.work.process(id);
    }

    return Screen(
      title: t('log.title', {'number': numberOf(line)}),
      onRefresh: site.engine.run,
      bottom: const {'review', 'pending_approval', 'approved'}.contains(log.status)
          ? _Bottom(log, unchecked: unchecked)
          : null,
      children: [
        Padding(
          padding: const EdgeInsets.only(bottom: 16),
          child: Wrap(
            spacing: 10,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                [name, t.date(log.date), if (log.shift != 'full_day') t.label('shifts', log.shift)].join(', '),
                style: TextStyle(color: context.tones.soft),
              ),
              Status(log.status),
            ],
          ),
        ),
        for (final change in waiting.where((change) => change.error != null)) Stopped(change),
        if (waiting.isNotEmpty && waiting.every((change) => change.error == null))
          Padding(
            padding: const EdgeInsets.only(bottom: 16),
            child: Sheet(
              padding: const EdgeInsets.all(16),
              children: [_Sending(id, fresh: fresh)],
            ),
          ),
        if (store.jsonFact('note:$id') case final Json note)
          Notice(
            ApiError.fromJson(note).text(t.locale),
            tone: Tone.gap,
            actions: [Press(t('common.close'), look: Look.quiet, onPressed: () => store.setFact('note:$id', null))],
          ),
        if (log.problem != null && log.status == 'review') Notice(t.label('problem', log.problem), tone: Tone.gap),
        if (log.returnNote != null && log.status == 'review')
          Notice('${t('log.returned')} ${log.returnNote}', tone: Tone.gap),
        if (log.status == 'processing')
          _Working(log)
        else if (log.status == 'draft') ...[
          if (!fresh) Notice(t(material ? 'log.draft_ready' : 'log.draft_empty')),
        ] else ...[
          Section(
            title: t('log.summary'),
            action: editable
                ? Press(
                    t('common.edit'),
                    look: Look.quiet,
                    icon: Icons.edit_outlined,
                    onPressed: () => go(context, _DayForm(log)),
                  )
                : null,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (log.logType == 'no_work')
                  Notice('${t('log.no_work')}: ${t.label('no_work_reasons', log.noWorkReason)}'),
                if (summary != null)
                  Sheet(
                    padding: const EdgeInsets.all(16),
                    children: [Text(summary, style: context.styles.bodyLarge!.copyWith(fontSize: 17))],
                  )
                else if (log.logType == 'normal')
                  Text(t('log.no_summary'), style: TextStyle(color: context.tones.soft)),
                Facts([
                  (
                    t('day.weather'),
                    [
                      t.label('weathers', log.weather),
                      log.weatherNote ?? '',
                    ].where((text) => text.isNotEmpty).join(', '),
                  ),
                  (t('day.hours_lost'), log.hoursLost == null ? null : t('day.hours', {'n': t.amount(log.hoursLost!)})),
                  (t('field.author'), log.author?.name),
                ]),
                _Forecast(log),
              ],
            ),
          ),
          if (log.openQuestions.isNotEmpty && editable)
            Section(
              title: t('log.questions'),
              note: t('log.questions_note'),
              child: Sheet(
                children: [
                  for (final question in log.openQuestions)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
                      child: Row(
                        children: [
                          Expanded(child: Text(question)),
                          Press(
                            t('log.question_done'),
                            look: Look.quiet,
                            onPressed: () => site.work.patch(log, {
                              'open_questions': [
                                for (final one in log.openQuestions)
                                  if (one != question) one,
                              ],
                            }),
                          ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
          if (log.logType == 'normal' && config != null) _Rows(log, config, editable: editable),
        ],
        if (log.status != 'processing') ...[
          if (log.photos.isNotEmpty)
            Section(
              title: t('capture.photos'),
              child: Photos(log, editable: writes && open),
            ),
          if (log.voiceNotes.isNotEmpty)
            Section(
              title: t('voice.title'),
              note: t('voice.note'),
              child: Voices(log, editable: writes && open),
            ),
        ],
        if (local.isNotEmpty)
          Section(
            title: t('outbox.title'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (local.any((one) => one.kind == 'photo'))
                  LocalPhotos([
                    for (final one in local)
                      if (one.kind == 'photo') one,
                  ], mayChange: false),
                if (local.any((one) => one.kind == 'voice'))
                  LocalVoices([
                    for (final one in local)
                      if (one.kind == 'voice') one,
                  ], mayDelete: false),
              ],
            ),
          ),
        if ((log.captureNotes ?? '').isNotEmpty && log.status != 'processing')
          Section(
            title: t('capture.note'),
            child: Sheet(padding: const EdgeInsets.all(16), children: [Text(log.captureNotes!)]),
          ),
        if (writes && open && log.logType == 'normal' && !fresh)
          Section(
            title: t('log.more'),
            child: Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                Press(
                  t(site.hears ? 'log.add_media' : 'log.add_photos'),
                  icon: Icons.add_a_photo_outlined,
                  onPressed: () => go(context, CaptureScreen(into: id)),
                ),
                if (readable)
                  Press(
                    t(log.processCount > 0 ? 'log.ai_again' : 'log.ai'),
                    icon: Icons.auto_awesome_outlined,
                    look: log.status == 'draft' ? Look.full : Look.plain,
                    onPressed: sendsMaterial ? null : process,
                  ),
                if (log.status == 'draft' && server)
                  Press(
                    t('capture.by_hand'),
                    icon: Icons.edit_outlined,
                    look: site.ai == 'none' ? Look.full : Look.plain,
                    onPressed: () => site.work.write(id),
                  ),
              ],
            ),
          ),
        if (writes && open && log.revision == 1)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Press(
              t('log.delete'),
              look: Look.danger,
              icon: Icons.delete_outline,
              onPressed: () async {
                if (await ask(
                      context,
                      title: t('log.delete_sure', {'number': numberOf(line)}),
                      text: t('log.delete_text'),
                      yes: t('common.yes_delete'),
                      danger: true,
                    ) &&
                    context.mounted) {
                  Navigator.pop(context);
                  site.work.delete(id);
                }
              },
            ),
          ),
      ],
    );
  }
}

int _unchecked(Log log) =>
    [for (final list in (log.json['items'] as Json).values) ...(list as List).cast<Json>()]
        .where((row) => row['needs_check'] == true)
        .length +
    log.photos.where((photo) => photo.needsCheck).length;

class _Sending extends StatelessWidget {
  const _Sending(this.id, {required this.fresh});

  final String id;
  final bool fresh;

  @override
  Widget build(BuildContext context) {
    final t = context.t, engine = Site.of(context).engine;
    final quiet = engine.sending != id;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        if (fresh) Text(t('sent.kept'), style: context.styles.titleSmall),
        SendingState(id),
        if (fresh && quiet) Text(t('app.sent_later'), style: TextStyle(color: context.tones.soft)),
      ],
    );
  }
}

/// What the server is doing with the log at this moment.
class _Working extends StatelessWidget {
  const _Working(this.log);

  final Log log;

  @override
  Widget build(BuildContext context) {
    final t = context.t, tones = context.tones;
    final progress = log.progress;
    return Section(
      child: Sheet(
        padding: const EdgeInsets.all(20),
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              Semantics(liveRegion: true, child: Text(t('working.title'), style: context.styles.titleMedium)),
              Text(t('app.working_note'), style: TextStyle(color: tones.soft)),
              for (final step in progress?.steps ?? const <ProgressStepsItem>[])
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 12,
                  children: [
                    SizedBox.square(
                      dimension: 24,
                      child: switch (step.state) {
                        'done' => Icon(Icons.check_circle, color: tones.good),
                        'failed' => Icon(Icons.error, color: tones.stop),
                        'next' => Icon(Icons.circle_outlined, color: tones.edge),
                        _ => const Padding(
                          padding: EdgeInsets.all(2),
                          child: CircularProgressIndicator(strokeWidth: 2.5),
                        ),
                      },
                    ),
                    Expanded(
                      child: Text(
                        '${t.label('working', step.step)}${step.total > 1 ? ' (${t.num_(step.done)}/${t.num_(step.total)})' : ''}, ${t.label('working', 'state_${step.state}')}',
                        style: TextStyle(color: step.state == 'next' ? tones.soft : null),
                      ),
                    ),
                  ],
                ),
              if (progress?.waitingFor != null)
                Notice(t.label('working', 'wait_${progress!.waitingFor}'), tone: Tone.gap),
            ],
          ),
        ],
      ),
    );
  }
}

/// Everything the day was made of, one list per subject, in the order of the printed report.
class _Rows extends StatelessWidget {
  const _Rows(this.log, this.config, {required this.editable});

  final Log log;
  final AppConfig config;
  final bool editable;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    List<Json> rows(String section) => ((log.json['items'] as Json)[section] as List).cast<Json>();
    final empty = [
      for (final section in sections)
        if (rows(section).isEmpty) section,
    ];
    void add(String section) => go(context, RowForm(log.id, section));
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final section in sections)
          if (rows(section).isNotEmpty)
            Section(
              title: t('sections.$section'),
              action: editable
                  ? Semantics(
                      label: '${t('log.add_row')}: ${t('sections.$section')}',
                      container: true,
                      excludeSemantics: true,
                      button: true,
                      onTap: () => add(section),
                      child: Press(t('log.add_row'), look: Look.quiet, icon: Icons.add, onPressed: () => add(section)),
                    )
                  : null,
              child: Sheet(
                children: [for (final row in rows(section)) _Row(log, config, section, row, editable: editable)],
              ),
            ),
        if (empty.isNotEmpty)
          Section(
            title: t('log.not_mentioned_title'),
            child: editable
                ? Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final section in empty)
                        Press(t('sections.$section'), icon: Icons.add, onPressed: () => add(section)),
                    ],
                  )
                : Text(
                    [for (final section in empty) t('sections.$section')].join(', '),
                    style: TextStyle(color: context.tones.soft),
                  ),
          ),
      ],
    );
  }
}

class _Row extends StatelessWidget {
  const _Row(this.log, this.config, this.section, this.row, {required this.editable});

  final Log log;
  final AppConfig config;
  final String section;
  final Json row;
  final bool editable;

  @override
  Widget build(BuildContext context) {
    final t = context.t, tones = context.tones;
    final data = row['data'] as Json;
    final (:title, :rest) = rowText(t, section, data, rulesOf(config, section));
    final check = row['needs_check'] == true;
    return Material(
      color: check ? tones.gapWash : Colors.transparent,
      child: InkWell(
        onTap: editable ? () => go(context, RowForm(log.id, section, row: row['id'] as String)) : null,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 4, 10),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 2,
                  children: [
                    Text(title, style: context.styles.titleSmall),
                    if (rest.isNotEmpty) Text(rest.join(' · '), style: TextStyle(color: tones.soft)),
                    if (data['resolved'] == true) Tag(t('log.resolved'), tone: Tone.good),
                    if (check)
                      Wrap(
                        spacing: 8,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Text(
                            t('log.check'),
                            style: TextStyle(color: tones.gap, fontWeight: FontWeight.w500),
                          ),
                          if (editable)
                            Press(
                              t('log.is_right'),
                              look: Look.quiet,
                              icon: Icons.check,
                              onPressed: () => Site.read(context).work.checkRow(log, row),
                            ),
                        ],
                      ),
                  ],
                ),
              ),
              Hear(log, row['source'] as Json, title: title),
              if (editable)
                Padding(
                  padding: const EdgeInsets.all(12),
                  child: Icon(
                    Icons.edit_outlined,
                    size: 20,
                    color: tones.teal,
                    semanticLabel: t('log.edit_row', {'what': title}),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class RowForm extends StatelessWidget {
  const RowForm(this.log, this.section, {this.row, super.key});

  final String log;
  final String section;
  final String? row;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, work = site.work;
    final log = site.store.log(this.log), config = site.store.config!;
    final rows = log == null ? const <Json>[] : ((log.json['items'] as Json)[section] as List).cast<Json>();
    final at = rows.indexWhere((one) => one['id'] == row);
    final now = at < 0 ? null : rows[at];
    if (log == null || row != null && now == null) {
      return Screen(title: t('sections.$section'), children: [Notice(t('app.row_gone'))]);
    }
    final spoken = now?['spoken'] as String?;
    final source = now?['source'] as Json?;
    void move(int by) {
      final ids = [for (final one in rows) one['id'] as String];
      work.orderRows(
        log,
        section,
        [...ids]
          ..removeAt(at)
          ..insert(at + by, ids[at]),
      );
    }

    return FormPage(
      title: t('sections.$section'),
      send: t(now == null ? 'log.add_row' : 'common.save'),
      fields: rowFields(t, config, section),
      values: now == null ? const {} : showRow(t, now['data'] as Json),
      above: spoken == null && source?['type'] != 'photo'
          ? null
          : Sheet(
              padding: const EdgeInsets.fromLTRB(16, 10, 8, 10),
              children: [
                Row(
                  children: [
                    Expanded(
                      child: spoken == null
                          ? Text(t('log.from_photo'))
                          : Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  t(source?['type'] == 'note' ? 'log.from_note' : 'log.from_voice'),
                                  style: context.styles.bodySmall,
                                ),
                                Text('“$spoken”'),
                              ],
                            ),
                    ),
                    Hear(log, source!, title: spoken ?? ''),
                  ],
                ),
              ],
            ),
      below: now == null
          ? null
          : (context, close) => Wrap(
              spacing: 8,
              children: [
                Press(
                  t('log.up'),
                  look: Look.quiet,
                  icon: Icons.arrow_upward,
                  onPressed: at > 0 ? () => move(-1) : null,
                ),
                Press(
                  t('log.down'),
                  look: Look.quiet,
                  icon: Icons.arrow_downward,
                  onPressed: at < rows.length - 1 ? () => move(1) : null,
                ),
                Press(
                  t('log.delete_row'),
                  look: Look.danger,
                  icon: Icons.delete_outline,
                  onPressed: () async {
                    if (await ask(
                      context,
                      title: t('log.delete_row_sure'),
                      yes: t('common.yes_delete'),
                      danger: true,
                    )) {
                      close();
                      work.deleteRow(log, row!);
                    }
                  },
                ),
              ],
            ),
      onSend: (values) async {
        final data = readRow(t, config, values);
        now == null ? work.addRow(log, section, data) : work.editRow(log, now, data);
      },
    );
  }
}

class _DayForm extends StatelessWidget {
  const _DayForm(this.log);

  final Log log;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, config = site.store.config!;
    final other = log.language == 'bn' ? 'en' : 'bn';
    return FormPage(
      title: t('day.title'),
      values: log.json,
      fields: [
        Field('summary_${log.language}', t('log.summary'), kind: Input.area, optional: true, max: 3000),
        if (log.json['summary_$other'] != null)
          Field('summary_$other', t('day.summary_$other'), kind: Input.area, optional: true, max: 3000),
        Field(
          'weather',
          t('day.weather'),
          kind: Input.choice,
          optional: true,
          options: choices(t, 'weathers', config.weather),
        ),
        Field('weather_note', t('day.weather_note'), optional: true, max: 300),
        Field('hours_lost', t('day.hours_lost_n'), kind: Input.number, optional: true),
        Field(
          'log_type',
          t('day.type'),
          kind: Input.choice,
          options: [('normal', t('day.worked')), ('no_work', t('log.no_work'))],
        ),
        Field(
          'no_work_reason',
          t('no_work.reason'),
          kind: Input.choice,
          options: choices(t, 'no_work_reasons', config.noWorkReasons),
          when: (values) => values['log_type'] == 'no_work',
        ),
        // Printed reports carry the date and shift in their number, so they stay once there is one.
        if (log.revision == 1) ...[
          Field('date', t('field.date'), kind: Input.date),
          Field('shift', t('field.shift'), kind: Input.choice, options: choices(t, 'shifts', config.shifts)),
        ],
      ],
      onSend: (values) async => site.work.patch(log, values),
    );
  }
}

/// What to do next with this log. Approving is always a decision of a person.
class _Bottom extends StatelessWidget {
  const _Bottom(this.log, {required this.unchecked});

  final Log log;
  final int unchecked;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, work = site.work;
    final server = site.store.serverLog(log.id) != null;
    // A decision about something that is not on the server yet would be about something else than what is seen.
    final waits = site.store
        .changes(log.id)
        .any(
          (change) =>
              change.error != null || const {'upload', 'process', 'delete'}.contains(change.kind) || change.isDecision,
        );
    final String text;
    final List<Widget> buttons;
    final report = Press(
      t(log.status == 'approved' ? 'log.report' : 'log.draft_pdf'),
      icon: Icons.picture_as_pdf_outlined,
      look: log.status == 'approved' ? Look.full : Look.plain,
      onPressed: server ? () => go(context, ReportScreen(log.id)) : null,
    );
    if (log.status == 'approved') {
      text = log.approvedBy == null || log.approvedAt == null
          ? ''
          : t('log.approved_by', {'name': log.approvedBy!.name, 'time': t.time(log.approvedAt!)});
      buttons = [
        if (site.approves)
          Press(
            t('log.reopen'),
            onPressed: waits
                ? null
                : () async {
                    if (await ask(
                      context,
                      title: t('log.reopen_title'),
                      text: t('log.reopen_text', {'n': log.revision + 1}),
                      yes: t('log.reopen'),
                    )) {
                      work.reopen(log);
                    }
                  },
          ),
        WhatsAppButton(log),
        report,
      ];
    } else {
      final pending = log.status == 'pending_approval';
      text = pending && !site.approves
          ? t('log.waiting', {'name': log.submittedBy?.name ?? ''})
          : unchecked > 0
          ? t('log.unchecked', {'n': unchecked})
          : t('log.checked');
      buttons = [
        report,
        if (pending && site.approves)
          Press(
            t('log.return'),
            onPressed: waits
                ? null
                : () => go(
                    context,
                    FormPage(
                      title: t('log.return'),
                      send: t('log.return'),
                      fields: [Field('note', t('log.return_note'), kind: Input.area, max: 500)],
                      onSend: (values) async => work.sendBack(log, values['note'] as String),
                    ),
                  ),
          ),
        if (site.approves)
          Press(
            t('log.approve'),
            icon: Icons.check,
            look: Look.full,
            onPressed: waits
                ? null
                : () async {
                    final question = unchecked > 0 ? 'log.approve_unchecked' : 'log.approve_text';
                    if (await ask(
                      context,
                      title: t('log.approve_title'),
                      text: t(question, {'n': unchecked}),
                      yes: t('log.approve'),
                    )) {
                      work.approve(log);
                    }
                  },
          )
        else if (site.writes && !pending)
          Press(t('log.submit'), look: Look.full, onPressed: waits ? null : () => work.submit(log)),
      ];
    }
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        if (text.isNotEmpty)
          Text(
            text,
            style: TextStyle(color: unchecked > 0 && log.status != 'approved' ? context.tones.gap : context.tones.soft),
          ),
        Wrap(alignment: WrapAlignment.end, spacing: 10, runSpacing: 10, children: buttons),
      ],
    );
  }
}

/// What the forecast model says of that day. A person decides, because nobody measured it on the site.
class _Forecast extends StatelessWidget {
  const _Forecast(this.log);

  final Log log;

  @override
  Widget build(BuildContext context) => !Site.of(context).works.has('weather')
      ? const SizedBox.shrink()
      : Known(
          quiet: true,
          waiting: const SizedBox.shrink(),
          ask: (works) => works.weather(log.project.id, log.date),
          builder: (context, weather) {
            final t = context.t, day = weather.days.firstOrNull;
            return day?.condition == null
                ? const SizedBox.shrink()
                : Padding(
                    padding: const EdgeInsets.only(top: 10),
                    child: Text(
                      '${t('weather.seen', {'what': t.label('weathers', day!.condition), 'rain': t.amount(rounded(day.rain ?? 0, 1)), 'high': day.high == null ? '—' : t.amount(day.high!.round())})} ${t('weather.source')}',
                      style: context.styles.bodySmall,
                    ),
                  );
          },
        );
}
