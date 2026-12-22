import 'base.dart';

Uri privacyPage(Site site) => site.address.replace(path: '${site.address.path}/privacy');

/// A new version comes from the store when the app did, and from geckox.net when the file was downloaded there.
Future<void> openUpdate(Site site) async {
  final url = site.release?.newest?.url;
  if (site.info.platform == 'android' && site.info.fromStore) {
    if (!await site.phone.open(Uri.parse('market://details?id=net.geckox.sitelog'))) {
      await site.phone.open(Uri.parse('https://play.google.com/store/apps/details?id=net.geckox.sitelog'));
    }
  } else if (url != null) {
    await site.phone.open(Uri.parse(url));
  }
}

/// What the person should know about their plan and this app, above everything else.
class AccessNotices extends StatelessWidget {
  const AccessNotices({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final access = site.me?.access;
    final update = site.release?.update ?? 'none';
    final notes = t.isBangla ? site.release?.newest?.notesBn : site.release?.newest?.notesEn;
    final usage = access?.usage;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (site.engine.signedOut)
          Notice(
            t('outbox.signed_out'),
            tone: Tone.stop,
            actions: [Doing(label: t('sign_in.again'), look: Look.full, work: () => again(site))],
          ),
        if (update != 'none')
          Notice(
            [t(update == 'required' ? 'app.update_required' : 'app.update_optional'), ?notes].join('\n'),
            tone: update == 'required' ? Tone.stop : Tone.plain,
            actions: [
              Press(
                t('app.update'),
                look: update == 'required' ? Look.full : Look.plain,
                onPressed: () => openUpdate(site),
              ),
            ],
          ),
        if (access?.state == 'suspended')
          Notice(t('access.suspended'), tone: Tone.stop)
        else if (access?.state == 'read_only')
          Notice(t('access.read_only'), tone: Tone.gap)
        else if (access?.state == 'grace' && access!.graceUntil != null)
          Notice(t('app.grace', {'date': t.date(access.graceUntil!)}), tone: Tone.gap)
        else ...[
          for (final (name, one) in [
            if (site.ai != 'none') ('ai_logs', usage?.aiLogs),
            if (site.hears) ('voice_minutes', usage?.voiceMinutes),
          ])
            if (one != null && (one.warn || one.full))
              Notice(
                t(one.full ? 'app.usage_full' : 'app.usage_warn', {
                  'what': t('usage.$name'),
                  'used': one.used,
                  'limit': one.limit ?? 0,
                  'date': access?.resetsAt == null ? '–' : t.date(access!.resetsAt!),
                }),
                tone: Tone.gap,
              ),
        ],
      ],
    );
  }

  static Future<void> again(Site site) async {
    try {
      await site.signIn();
    } on SignInStopped {
      // They know that they stopped.
    }
  }
}
