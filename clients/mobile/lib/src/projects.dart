import 'base.dart';
import 'form.dart';
import 'place.dart';
import 'works/project.dart';

class ProjectsScreen extends StatelessWidget {
  const ProjectsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t;
    final writes = site.running && (site.rights?.projectsWrite ?? false);
    final projects = site.store.projects(all: true);
    final used = site.me?.access.usage.projects;
    return Screen(
      title: t('nav.projects'),
      onRefresh: site.engine.run,
      children: [
        if (used?.limit != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: Text(
              t('projects.used', {'used': used!.used, 'limit': used.limit!}),
              style: TextStyle(color: context.tones.soft),
            ),
          ),
        if (writes)
          Padding(
            padding: const EdgeInsets.only(bottom: 20),
            child: Press(t('projects.add'), icon: Icons.add, onPressed: () => go(context, const ProjectForm())),
          ),
        if (projects.isEmpty)
          Empty(t('today.no_projects'))
        else
          Sheet(
            children: [
              for (final project in projects)
                ListTile(
                  title: Text(t.project(project.nameBn, project.nameEn)),
                  subtitle: Text([project.code, ?project.location].join(', ')),
                  trailing: project.status == 'active' ? const Icon(Icons.chevron_right) : Tag(t('projects.archived')),
                  onTap: () => go(context, ProjectScreen(project.id)),
                ),
            ],
          ),
      ],
    );
  }
}

/// Projects belong to the whole company and its plan, so they are changed on the server directly.
class ProjectForm extends StatefulWidget {
  const ProjectForm({this.project, super.key});

  final String? project;

  @override
  State<ProjectForm> createState() => _ProjectFormState();
}

class _ProjectFormState extends State<ProjectForm> {
  final _key = newId();

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, store = site.store;
    final project = widget.project == null ? null : store.project(widget.project!);
    final active = project?.status == 'active';
    String words(String locale) => Texts(locale, 'en')('projects.place_wrong');
    return FormPage(
      title: t(project == null ? 'projects.add' : 'projects.edit'),
      send: t(project == null ? 'projects.add' : 'common.save'),
      values: project == null
          ? const {}
          : {
              ...project.json,
              'glossary_terms': project.glossaryTerms.join(', '),
              if (project.latitude != null) 'place': '${project.latitude}, ${project.longitude}',
            },
      fields: [
        Field('name_bn', t('projects.name_bn')),
        Field('name_en', t('projects.name_en'), optional: true, hint: t('projects.name_en_hint')),
        Field('code', t('projects.code'), max: 20, optional: project == null, hint: t('projects.code_hint')),
        Field('client', t('projects.client'), optional: true),
        Field('consultant', t('projects.consultant'), optional: true),
        Field('location', t('projects.location'), optional: true, max: 400),
        Field(
          'place',
          t('projects.place'),
          optional: true,
          max: 60,
          hint: t('projects.place_note'),
          find: t('projects.i_am_here'),
          onFind: () async {
            final at = await askPlace(context);
            return at == null ? null : '${at.latitude}, ${at.longitude}';
          },
        ),
        Field('starts_on', t('projects.starts'), kind: Input.date, optional: true),
        Field('ends_on', t('projects.ends'), kind: Input.date, optional: true),
        // For the AI that hears recordings.
        if (site.hears)
          Field(
            'glossary_terms',
            t('projects.words'),
            kind: Input.area,
            optional: true,
            max: 5000,
            hint: t('projects.words_hint'),
          ),
      ],
      below: project == null
          ? null
          : (context, close) => Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 6,
              children: [
                Text(
                  t(active ? 'projects.archive_note' : 'projects.reopen_note'),
                  style: TextStyle(color: context.tones.soft),
                ),
                Doing(
                  label: t(active ? 'projects.archive' : 'projects.reopen'),
                  work: () async {
                    store.putProject(
                      (await site.client.updateProject(project.id, {
                        'status': active ? 'archived' : 'active',
                        'lock_version': project.lockVersion,
                      })).json,
                    );
                    close();
                  },
                ),
              ],
            ),
      onSend: (values) async {
        final typed = values.remove('place') as String?, place = readPlace(typed ?? '');
        if (place == null) {
          throw ApiError('VALIDATION', bn: words('bn'), en: words('en'));
        }
        final body = {
          ...values,
          'latitude': place.$1,
          'longitude': place.$2,
          if (site.hears)
            'glossary_terms': [
              for (final word in ((values['glossary_terms'] as String?) ?? '').split(RegExp('[,\n،]')))
                if (word.trim().isNotEmpty) word.trim(),
            ],
        };
        final saved = project == null
            ? await site.client.createProject(body, key: _key)
            : await site.client.updateProject(project.id, {...body, 'lock_version': project.lockVersion});
        store.putProject(saved.json);
      },
    );
  }
}

/// "23.81, 90.41" as a phone or a map writes it. Null when it is something else.
(double?, double?)? readPlace(String text) {
  final parts = [
    for (final one in englishDigits(text).split(RegExp(r'[,\s]+')))
      if (one.isNotEmpty) double.tryParse(one),
  ];
  if (parts.isEmpty) {
    return (null, null);
  }
  return parts.length == 2 && !parts.contains(null) && parts[0]!.abs() <= 90 && parts[1]!.abs() <= 180
      ? (parts[0], parts[1])
      : null;
}
