import '../base.dart';
import '../form.dart';
import 'book.dart';
import 'files.dart';
import 'known.dart';
import 'links.dart';
import 'pieces.dart';
import 'project.dart';
import 'record_form.dart';

/// Steps that need a word of explanation.
const _why = {'rejected', 'draft', 'refused', 'cancelled', 'answered', 'fixed'};

/// Everything about one record.
class RecordScreen extends StatelessWidget {
  const RecordScreen(this.id, {super.key});

  final String id;

  @override
  Widget build(BuildContext context) => WithKinds(whole: true, builder: (context, kinds) => _Page(id, kinds));
}

class _Page extends StatelessWidget {
  const _Page(this.id, this.kinds);

  final String id;
  final Map<String, Kind> kinds;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    return Known(
      ask: (works) => works.record(id),
      builder: (context, record) =>
          kinds[record.kind] == null ? Notice(t('works.no_right')) : RecordBody(record, kinds),
      page: (context, kept, body) => Screen(
        title: kept == null ? '' : kinds[kept.kind]?.label ?? kept.title,
        onRefresh: () => refresh(site),
        actions: [
          if (kept != null && (kinds[kept.kind]?.pdf ?? false))
            Builder(
              builder: (context) => IconButton(
                icon: const Icon(Icons.picture_as_pdf_outlined),
                tooltip: 'PDF',
                onPressed: () => _pdf(context, kept),
              ),
            ),
        ],
        children: [body],
      ),
    );
  }

  Future<void> _pdf(BuildContext context, Record record) async {
    final site = Site.read(context), name = '${record.number}.pdf';
    say(context, site.texts('common.loading'));
    try {
      final file = site.store.file('kept/$name');
      await file.writeAsBytes(await site.client.recordPdf(record.id, language: site.texts.locale));
      if (context.mounted) {
        ScaffoldMessenger.of(context).hideCurrentSnackBar();
        await showFile(context, file, name);
      }
    } on ApiError catch (error) {
      if (context.mounted) {
        say(context, error.text(site.texts.locale));
      }
    }
  }
}

class RecordBody extends StatelessWidget {
  const RecordBody(this.record, this.kinds, {super.key});

  final Record record;
  final Map<String, Kind> kinds;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, works = site.works;
    final kind = kinds[record.kind]!, may = site.running && !site.tooOld;
    final next = [
      for (final name in nextKinds[record.kind] ?? const <String>[])
        if (kinds[name] != null && site.adds(kinds[name]!)) kinds[name]!,
    ];
    final changes = may && record.can.change && record.kind != 'checkin';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(record.title, style: context.styles.headlineSmall),
        Padding(
          padding: const EdgeInsets.only(top: 4, bottom: 16),
          child: Wrap(
            spacing: 10,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(t.num_(record.number), style: TextStyle(color: context.tones.soft)),
              if (kind.statuses.length > 1) StepTag(record.status, record.statusLabel),
              if (record.project case final RecordProject project)
                Press(project.name, look: Look.quiet, onPressed: () => go(context, ProjectScreen(project.id))),
            ],
          ),
        ),
        if (may && record.can.steps.isNotEmpty || changes || next.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 20),
            child: Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                if (may)
                  for (final (n, step) in record.can.steps.indexed)
                    if (_why.contains(step.value))
                      Press(step.label, onPressed: () => go(context, _Reason(record, step)))
                    else
                      Doing(
                        label: step.label,
                        look: n == 0 ? Look.full : Look.plain,
                        work: () => works.put(
                          (client) => client.moveRecord(record.id, {
                            'status': step.value,
                            'note': null,
                            'lock_version': record.lockVersion,
                          }),
                        ),
                      ),
                if (changes)
                  Press(
                    t('common.edit'),
                    icon: Icons.edit_outlined,
                    onPressed: () => go<Saved>(context, RecordFormScreen(record.kind, record: record)),
                  ),
                for (final one in next)
                  Press(
                    one.name != record.kind
                        ? one.label
                        : t(one.name == 'drawing' ? 'works.new_revision' : 'works.copy'),
                    look: Look.quiet,
                    icon: Icons.add,
                    onPressed: () =>
                        add(context, RecordFormScreen(one.name, project: record.project?.id, from: record.id)),
                  ),
              ],
            ),
          ),
        _Values(kind, record),
        for (final part in kind.lines)
          if ((record.lines[part.name] as List?)?.isNotEmpty ?? false)
            Section(
              title: part.label,
              child: _Lines(part.fields, (record.lines[part.name] as List).cast<Json>(), record),
            ),
        if (kind.files || record.files.isNotEmpty) RecordFiles(record),
        if (kind.signature &&
            may &&
            record.can.files &&
            !record.files.any((file) => file.name.startsWith('signature.')))
          Section(
            title: t('works.signature'),
            child: SignaturePad(
              onSave: (file) => works.put((client) => client.addRecordFile(record.id, file, key: newId())),
            ),
          ),
        Fold(
          title: t('works.history'),
          child: (context) => Known(
            ask: (works) => works.history(record.id, record.lockVersion),
            builder: (context, history) => _History(history.events),
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 12),
          child: Text(
            [
              t('works.written_by', {'name': record.createdBy?.name ?? '—', 'time': t.time(record.createdAt)}),
              if (record.checkedBy != null) t('works.checked_by', {'name': record.checkedBy!}),
              if (record.decidedBy != null && record.decidedAt != null)
                t('works.decided_by', {'name': record.decidedBy!.name, 'time': t.time(record.decidedAt!)}),
            ].join(' '),
            style: context.styles.bodySmall,
          ),
        ),
        if (may && record.can.change)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Doing(
              label: t('common.delete'),
              icon: Icons.delete_outline,
              look: Look.danger,
              work: () async {
                if (await ask(
                  context,
                  title: t('works.delete_sure', {'name': record.title}),
                  yes: t('common.yes_delete'),
                  danger: true,
                )) {
                  await site.client.deleteRecord(record.id, {'lock_version': record.lockVersion});
                  if (context.mounted) {
                    // First away from here, or this page would ask for what is gone.
                    Navigator.pop(context);
                  }
                  site.store.round.value++;
                }
              },
            ),
          ),
      ],
    );
  }
}

class _Reason extends StatelessWidget {
  const _Reason(this.record, this.step);

  final Record record;
  final RecordCanStepsItem step;

  @override
  Widget build(BuildContext context) => FormPage(
    title: step.label,
    send: step.label,
    fields: [Field('note', context.t('works.why'), kind: Input.area, optional: true, max: 500)],
    onSend: (values) => Site.read(context).works.put(
      (client) => client.moveRecord(record.id, {
        'status': step.value,
        'note': values['note'],
        'lock_version': record.lockVersion,
      }),
    ),
  );
}

/// A value, and the way to what it points to.
class _Value extends StatelessWidget {
  const _Value(this.field, this.value, this.record);

  final KindField field;
  final Object? value;
  final Record record;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    if (const {'ref', 'refs'}.contains(field.type) && !isEmptyValue(value)) {
      final ids = value is List ? (value! as List).cast<String>() : [value! as String];
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final id in ids)
            MergeSemantics(
              child: InkWell(
                onTap: () => go(context, RecordScreen(id)),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
                  child: Semantics(
                    button: true,
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      widthFactor: 1,
                      heightFactor: 1,
                      child: Text(
                        (record.refs[id] as Json?)?['title'] as String? ?? '—',
                        style: TextStyle(color: context.tones.teal, fontWeight: FontWeight.w500),
                      ),
                    ),
                  ),
                ),
              ),
            ),
        ],
      );
    }
    return Text(show(t, field.type, value, field: field, refs: record.refs));
  }
}

class _Values extends StatelessWidget {
  const _Values(this.kind, this.record);

  final Kind kind;
  final Record record;

  @override
  Widget build(BuildContext context) {
    final fields = [
      for (final field in kind.fields)
        if (!silentTypes.contains(field.type) &&
            field.name != 'words' &&
            !isEmptyValue(record.data[field.name]) &&
            record.data[field.name] != false)
          field,
    ];
    return fields.isEmpty
        ? const SizedBox.shrink()
        : Padding(
            padding: const EdgeInsets.only(bottom: 28),
            child: Sheet(
              children: [
                for (final field in fields)
                  MergeSemantics(
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(field.label, style: context.styles.bodySmall),
                          if (isMoney(field.type))
                            Text(
                              taka(context.t, record.data[field.name] as num),
                              style: const TextStyle(fontWeight: FontWeight.w600),
                            )
                          else
                            _Value(field, record.data[field.name], record),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          );
  }
}

class _Lines extends StatelessWidget {
  const _Lines(this.fields, this.lines, this.record);

  final List<KindField> fields;
  final List<Json> lines;
  final Record record;

  @override
  Widget build(BuildContext context) {
    // A column that is empty everywhere says nothing.
    final shown = [
      for (final field in fields)
        if (field.type != 'uuid' && lines.any((line) => line[field.name] != null && line[field.name] != false)) field,
    ];
    return WideTable(
      columns: [for (final field in shown) TableHead(field.label, number: isNumber(field.type))],
      rows: [
        for (final line in lines) [for (final field in shown) _Value(field, line[field.name], record)],
      ],
    );
  }
}

/// The papers and photos of a record.
class RecordFiles extends StatelessWidget {
  const RecordFiles(this.record, {super.key});

  final Record record;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, may = site.running && !site.tooOld;
    return Section(
      title: t('works.files'),
      action: may && record.can.files
          ? Doing(
              label: t('works.add_file'),
              icon: Icons.attach_file,
              look: Look.quiet,
              work: () async {
                final files = await gather(context);
                for (final file in files) {
                  await site.works.put((client) => client.addRecordFile(record.id, file, key: newId()));
                }
              },
            )
          : null,
      child: record.files.isEmpty
          ? Text(t('works.no_files'), style: TextStyle(color: context.tones.soft))
          : Sheet(
              children: [
                for (final file in record.files)
                  ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                    leading: SizedBox(
                      width: 72,
                      height: 54,
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(8),
                        child: file.mime.startsWith('image/')
                            ? FilePicture(file)
                            : ColoredBox(
                                color: context.tones.sunk,
                                child: Icon(Icons.picture_as_pdf_outlined, color: context.tones.soft),
                              ),
                      ),
                    ),
                    title: Text(file.name),
                    subtitle: Text(t.bytes(file.bytes)),
                    trailing: may && record.can.change
                        ? IconButton(
                            icon: const Icon(Icons.delete_outline),
                            color: context.tones.stop,
                            tooltip: '${t('common.delete')}: ${file.name}',
                            onPressed: () async {
                              if (await ask(
                                context,
                                title: t('works.delete_sure', {'name': file.name}),
                                yes: t('common.yes_delete'),
                                danger: true,
                              )) {
                                try {
                                  await site.works.put((client) => client.deleteRecordFile(file.id));
                                } on ApiError catch (error) {
                                  if (context.mounted) {
                                    say(context, error.text(t.locale));
                                  }
                                }
                              }
                            },
                          )
                        : null,
                    onTap: () async {
                      try {
                        await openFileOf(context, file);
                      } on ApiError catch (error) {
                        if (context.mounted) {
                          say(context, error.text(t.locale));
                        }
                      }
                    },
                  ),
              ],
            ),
    );
  }
}

/// Who changed what, and when.
class _History extends StatelessWidget {
  const _History(this.events);

  final List<RecordEvent> events;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    // The server has already put words in place of codes.
    String words(String type, Object? value) =>
        show(t, const {'pick', 'ref', 'person', 'project', 'refs'}.contains(type) ? 'text' : type, value);
    return Sheet(
      children: [
        for (final event in events)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(t.label('events', event.action), style: context.styles.titleSmall),
                Text([?event.by, t.time(event.createdAt)].join(', '), style: context.styles.bodySmall),
                if (event.note != null) Text(event.note!),
                for (final change in event.changes)
                  Text(
                    '${change.field}: ${words(change.type, change.old)} → ${words(change.type, change.fresh)}',
                    style: context.styles.bodySmall!.copyWith(color: context.tones.ink),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
