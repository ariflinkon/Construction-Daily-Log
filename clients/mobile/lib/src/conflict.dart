import 'base.dart';
import 'log.dart';
import 'rows.dart';

/// Something the server refused. Both versions are kept, and the person decides.
class Stopped extends StatelessWidget {
  const Stopped(this.change, {super.key});

  final Change change;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, engine = site.engine, store = site.store;
    final error = change.error!;
    final current = error.details['current'];
    Future<void> drop(String title, String text) async {
      if (await ask(
            context,
            title: title,
            text: text,
            yes: t('common.yes_delete'),
            no: t('common.keep'),
            danger: true,
          ) &&
          context.mounted) {
        final gone = change.kind == 'create' || error.code == 'NOT_FOUND';
        if (gone) {
          Navigator.pop(context);
          store.giveUp(change.log);
        } else if (change.kind == 'upload') {
          store.removeMedia(change.target!);
        } else {
          engine.keepTheirs(change);
        }
      }
    }

    if (change.kind == 'create' && error.code == 'LOG_EXISTS') {
      final other = error.details['log_id'] as String?;
      return Notice(
        error.text(t.locale),
        tone: Tone.gap,
        actions: [
          if (other != null && change.body['log_type'] != 'no_work')
            Press(
              t('outbox.add_to_existing'),
              look: Look.full,
              onPressed: () {
                engine.addToExisting(change);
                Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => LogScreen(other)));
              },
            ),
          if (other != null && store.log(other) != null)
            Press(t('log.open_existing'), onPressed: () => go(context, LogScreen(other))),
          Press(
            t('common.delete'),
            look: Look.danger,
            onPressed: () => drop(t('outbox.delete_title'), t('outbox.delete_text')),
          ),
        ],
      );
    }
    if (error.code == 'CONFLICT' && change.isDecision) {
      return Notice(
        t('app.changed_since', {'what': t('app.did_${change.kind}')}),
        tone: Tone.gap,
        actions: [
          Press(t('app.still_do'), look: Look.full, onPressed: () => engine.keepMine(change)),
          Press(t('app.do_not'), onPressed: () => engine.keepTheirs(change)),
        ],
      );
    }
    if (error.code == 'CONFLICT' && current is Json) {
      return Both(change, current);
    }
    return Notice(
      '${t('app.not_accepted')} ${error.text(t.locale)}',
      tone: Tone.stop,
      actions: [
        Press(t('common.try_again'), onPressed: () => engine.retry(change.log)),
        Press(
          t('app.drop_change'),
          look: Look.danger,
          onPressed: () => drop(t('app.drop_change_sure'), t('app.drop_change_text')),
        ),
      ],
    );
  }
}

/// The same field changed on two devices, side by side.
class Both extends StatelessWidget {
  const Both(this.change, this.current, {super.key});

  final Change change;
  final Json current;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, config = site.store.config;
    final isRow = change.kind == 'item_edit';
    final theirs = isRow ? current['data'] as Json : current;
    final mine = isRow ? change.body['data'] as Json : change.body;
    final fields = clashes(change.base, mine, theirs);
    final section = current['section'] as String?;
    String words(Json values, String field) {
      final value = values[field];
      if (isRow && config != null && section != null) {
        final rules = rulesOf(config, section);
        final title = rules.firstWhere((rule) => rule.type == 'text' && rule.required).name;
        if (field != title && value != null) {
          final rest = rowText(t, section, {field: value, title: ''}, rules).rest;
          return rest.firstWhere((text) => !text.endsWith(t('log.not_mentioned')), orElse: () => '$value');
        }
      }
      return switch (value) {
        null => '–',
        final num number => t.amount(number),
        final bool yes => t(yes ? 'common.yes' : 'common.no'),
        _ => switch (field) {
          'weather' => t.label('weathers', '$value'),
          'log_type' => t(value == 'no_work' ? 'log.no_work' : 'day.worked'),
          'no_work_reason' => t.label('no_work_reasons', '$value'),
          'category' => t.label('photo_categories', '$value'),
          'related_section' => t.label('sections', '$value'),
          'shift' => t.label('shifts', '$value'),
          'date' => t.date('$value'),
          _ => '$value',
        },
      };
    }

    Widget side(String title, Json values, String button, VoidCallback onKeep) => Sheet(
      padding: const EdgeInsets.all(14),
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            Text(title, style: context.styles.bodySmall),
            for (final field in fields.isEmpty ? mine.keys : fields)
              Text(words(values, field), style: context.styles.bodyLarge),
            const SizedBox(height: 4),
            Press(button, onPressed: onKeep),
          ],
        ),
      ],
    );

    return Padding(
      padding: const EdgeInsets.only(bottom: 20),
      child: DecoratedBox(
        decoration: BoxDecoration(color: context.tones.gapWash, borderRadius: BorderRadius.circular(16)),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              Semantics(
                liveRegion: true,
                child: Text(t('app.both_title'), style: context.styles.titleSmall!.copyWith(color: context.tones.gap)),
              ),
              Text(t('app.both_text')),
              side(t('app.mine'), mine, t('app.keep_mine'), () => site.engine.keepMine(change)),
              side(t('app.theirs'), theirs, t('app.keep_theirs'), () => site.engine.keepTheirs(change)),
            ],
          ),
        ),
      ),
    );
  }
}
