import 'dart:async';
import 'dart:io';

import 'package:flutter/services.dart';
import 'package:pdfrx/pdfrx.dart';

import 'base.dart';
import 'form.dart';
import 'today.dart';

/// Asks for a PDF, waits until the server built it, and keeps the file on the phone.
class Built extends StatefulWidget {
  const Built(this.request, {this.kept, super.key});

  /// Answers with the report as it is now.
  final Future<Report> Function() request;

  /// One that was built before, for when there is no network.
  final Report? kept;

  @override
  State<Built> createState() => _BuiltState();
}

class _BuiltState extends State<Built> {
  Report? _report;
  File? _file;
  String? _problem;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _look(widget.request, const Duration(milliseconds: 1500));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _look(Future<Report> Function() request, Duration wait) async {
    final site = Site.read(context);
    try {
      final report = await request();
      if (!mounted) {
        return;
      }
      if (report.status == 'failed') {
        setState(() => _problem = site.texts('report.failed'));
      } else if (report.status == 'ready') {
        site.store.putReport(report.json);
        await _show(site, report);
      } else {
        _timer = Timer(
          wait,
          () => _look(
            () => site.client.report(report.id),
            wait * 1.4 > const Duration(seconds: 8) ? const Duration(seconds: 8) : wait * 1.4,
          ),
        );
      }
    } on ApiError catch (error) {
      if (!mounted) {
        return;
      }
      final kept = widget.kept;
      if (error.passing && kept != null && _fileOf(site, kept).existsSync()) {
        return _show(site, kept);
      }
      setState(() => _problem = error.text(site.texts.locale));
    }
  }

  static File _fileOf(Site site, Report report) => site.store.file('kept/${report.id}.pdf');

  Future<void> _show(Site site, Report report) async {
    final file = _fileOf(site, report);
    if (!file.existsSync()) {
      final part = await File('${file.path}.part').writeAsBytes(await site.client.reportFile(report.id));
      await part.rename(file.path);
    }
    if (mounted) {
      setState(() {
        _report = report;
        _file = file;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t, report = _report;
    if (_problem != null) {
      return Notice(
        _problem!,
        tone: Tone.stop,
        actions: [
          Press(
            t('common.try_again'),
            onPressed: () {
              setState(() => _problem = null);
              _look(widget.request, const Duration(milliseconds: 1500));
            },
          ),
        ],
      );
    }
    return report == null
        ? Waiting(t('report.building'))
        : _Card(report, _file!, onChanged: (now) => setState(() => _report = now));
  }
}

class _Card extends StatelessWidget {
  const _Card(this.report, this.file, {required this.onChanged});

  final Report report;
  final File file;
  final ValueChanged<Report> onChanged;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final phone = site.phone;
    return Sheet(
      padding: const EdgeInsets.all(16),
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Text(report.fileName, style: context.styles.titleSmall),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(
                  '${t('report.pages', {'n': report.pages ?? 0})}, ${t.bytes(report.bytes ?? 0)}',
                  style: TextStyle(color: context.tones.soft),
                ),
                if (report.draft) Tag(t('report.draft'), tone: Tone.gap),
                if (report.revokedAt != null) Tag(t('report.revoked'), tone: Tone.stop),
              ],
            ),
            if (!report.translated) Text(t('report.not_translated'), style: TextStyle(color: context.tones.gap)),
            Press(
              t('report.open'),
              look: Look.full,
              icon: Icons.picture_as_pdf_outlined,
              onPressed: () => go(context, PdfScreen(file, report.fileName)),
            ),
            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                Builder(
                  builder: (context) => Doing(
                    label: t('report.send'),
                    icon: Icons.share_outlined,
                    work: () => phone.shareFile(file, report.fileName, placeOf(context)),
                  ),
                ),
                Doing(
                  label: t('app.save_file'),
                  icon: Icons.download_outlined,
                  work: () async {
                    if (await phone.save(file, report.fileName) && context.mounted) {
                      say(context, t('common.saved'));
                    }
                  },
                ),
                if (site.writes && !report.draft && report.revokedAt == null)
                  Press(
                    t('share.title'),
                    icon: Icons.link,
                    onPressed: () => go(context, ShareScreen(report, onRevoked: onChanged)),
                  ),
              ],
            ),
          ],
        ),
      ],
    );
  }
}

class PdfScreen extends StatelessWidget {
  const PdfScreen(this.file, this.name, {super.key});

  final File file;
  final String name;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(name, style: context.styles.titleSmall)),
    body: PdfViewer.file(file.path, params: PdfViewerParams(backgroundColor: context.tones.sunk)),
  );
}

class ReportScreen extends StatefulWidget {
  const ReportScreen(this.log, {super.key});

  final String log;

  @override
  State<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends State<ReportScreen> {
  String? _language;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final log = store.log(widget.log);
    if (log == null) {
      return Screen(title: t('log.report'), children: [Notice(t('app.log_gone_text'))]);
    }
    final language = _language ?? log.language;
    final approved = log.status == 'approved';
    final kept = store
        .reports(log: log.id)
        .where((one) => one.language == language && one.draft == !approved && one.revision == log.revision)
        .firstOrNull;
    final earlier = [
      for (final one in store.reports(log: log.id))
        if (!one.draft && one.language == language && (one.revision != log.revision || !approved)) one,
    ];
    return Screen(
      title: t('report.title', {'number': numberOf(LogLine(log.json))}),
      note: '${t.project(log.project.nameBn, log.project.nameEn)}, ${t.date(log.date)}',
      children: [
        if (!approved) Notice(t('report.is_draft'), tone: Tone.gap),
        if (store.changes(log.id).isNotEmpty) Notice(t('app.report_older')),
        Padding(
          padding: const EdgeInsets.only(bottom: 16),
          child: Labelled.group(
            t('report.language'),
            Segments(
              value: language,
              options: [
                for (final one in const ['bn', 'en']) (one, t('report.$one')),
              ],
              onChanged: (value) => setState(() => _language = value),
            ),
          ),
        ),
        Section(
          child: Built(
            () => site.client.createReport(log.id, {
              'language': language,
              'revision': approved ? log.revision : null,
            }, key: newId()),
            key: ValueKey('${log.lockVersion}$language$approved'),
            kept: kept,
          ),
        ),
        if (approved)
          Section(
            title: t('whatsapp.title'),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: WhatsAppButton(log, language: language),
            ),
          ),
        if (earlier.isNotEmpty)
          Section(
            title: t('report.which'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: [
                for (final one in earlier) Built(() => site.client.report(one.id), kept: one, key: ValueKey(one.id)),
              ],
            ),
          ),
      ],
    );
  }
}

/// One tap: the summary of the day opens in WhatsApp, where the person sees it before sending.
class WhatsAppButton extends StatelessWidget {
  const WhatsAppButton(this.log, {this.language, super.key});

  final Log log;
  final String? language;

  @override
  Widget build(BuildContext context) => Builder(
    builder: (context) => Doing(
      label: 'WhatsApp',
      icon: Icons.chat_outlined,
      work: () async {
        final site = Site.read(context);
        final from = placeOf(context);
        final text = (await site.client.whatsappSummary(log.id, lang: language ?? log.language)).text;
        if (!await site.phone.open(Uri(scheme: 'whatsapp', host: 'send', queryParameters: {'text': text}))) {
          // Without WhatsApp the text goes to any other app.
          await site.phone.shareText(text, from);
        }
      },
    ),
  );
}

/// A link for the client, who needs no account.
class ShareScreen extends StatefulWidget {
  const ShareScreen(this.report, {required this.onRevoked, super.key});

  final Report report;
  final ValueChanged<Report> onRevoked;

  @override
  State<ShareScreen> createState() => _ShareScreenState();
}

class _ShareScreenState extends State<ShareScreen> {
  List<ShareLink>? _links;
  String? _new, _problem;
  int _days = 30;

  Client get _client => Site.read(context).client;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final links = (await _client.shareLinks(widget.report.id)).shareLinks;
      if (mounted) {
        setState(() => _links = links);
      }
    } on ApiError catch (error) {
      if (mounted) {
        setState(() => _problem = error.text(Site.read(context).texts.locale));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    return Screen(
      title: t('share.title'),
      note: t('share.note'),
      children: [
        if (_problem != null) Notice(_problem!, tone: Tone.stop),
        if (_new != null)
          Notice(
            '${t('share.ready')}\n$_new',
            tone: Tone.good,
            actions: [
              Press(
                t('common.copy'),
                icon: Icons.copy,
                onPressed: () async {
                  await Clipboard.setData(ClipboardData(text: _new!));
                  if (context.mounted) {
                    say(context, t('common.copied'));
                  }
                },
              ),
              Builder(
                builder: (context) => Press(
                  t('report.send'),
                  icon: Icons.share_outlined,
                  onPressed: () => site.phone.shareText(_new!, placeOf(context)),
                ),
              ),
            ],
          ),
        Section(
          title: t('share.how_long'),
          child: Wrap(
            spacing: 12,
            runSpacing: 12,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Segments(
                value: _days,
                options: [
                  for (final days in const [3, 7, 30]) (days, t('share.days', {'n': days})),
                ],
                onChanged: (value) => setState(() => _days = value),
              ),
              Doing(
                label: t('share.make'),
                look: Look.full,
                work: () async {
                  final link = await _client.createShareLink(widget.report.id, {'days': _days}, key: newId());
                  if (mounted) {
                    setState(() => _new = link.url);
                    await _load();
                  }
                },
              ),
            ],
          ),
        ),
        if (_links == null && _problem == null) Waiting(t('common.loading')),
        if (_links?.isNotEmpty ?? false)
          Section(
            child: Sheet(
              children: [
                for (final link in _links!)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 8, 10),
                    child: Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                link.works
                                    ? t('share.until', {'date': t.date(link.expiresAt)})
                                    : t(link.revokedAt == null ? 'share.ended' : 'share.stopped'),
                              ),
                              Text(t('share.views', {'n': link.views}), style: context.styles.bodySmall),
                              for (final receipt in link.acknowledgements)
                                Text(
                                  t('share.received', {
                                    'name': [receipt.name, ?receipt.organisation].join(', '),
                                  }),
                                  style: TextStyle(color: context.tones.good),
                                ),
                            ],
                          ),
                        ),
                        if (link.works)
                          Doing(
                            label: t('share.stop'),
                            look: Look.quiet,
                            work: () async {
                              await _client.revokeShareLink(link.id);
                              await _load();
                            },
                          ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        if (site.approves)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Doing(
              label: t('share.revoke'),
              look: Look.danger,
              work: () async {
                if (await ask(
                  context,
                  title: t('share.revoke'),
                  text: t('share.revoke_sure'),
                  yes: t('share.revoke'),
                  danger: true,
                )) {
                  final report = await _client.revokeReport(widget.report.id);
                  site.store.putReport(report.json);
                  widget.onRevoked(report);
                  if (context.mounted) {
                    Navigator.pop(context);
                  }
                }
              },
            ),
          ),
      ],
    );
  }
}
