import '../base.dart';
import '../form.dart';
import '../projects.dart';
import 'attendance.dart';
import 'book.dart';
import 'figure.dart';
import 'known.dart';
import 'menu.dart';
import 'schedule.dart';
import 'timeline.dart';

/// Everything about one project.
class ProjectScreen extends StatefulWidget {
  const ProjectScreen(this.id, {super.key});

  final String id;

  @override
  State<ProjectScreen> createState() => _ProjectScreenState();
}

class _ProjectScreenState extends State<ProjectScreen> {
  int? _made;

  @override
  Widget build(BuildContext context) {
    final site = Site.of(context), t = context.t, project = site.store.project(widget.id), id = widget.id;
    if (project == null) {
      return Screen(title: t('nav.projects'), children: [Empty(t('works.nothing_found'))]);
    }
    final plans = (site.rights?.planWrite ?? false) && site.running && !site.tooOld;
    return Screen(
      title: t.project(project.nameBn, project.nameEn),
      note: [project.code, ?project.location].join(' · '),
      onRefresh: () => refresh(site),
      actions: [
        if (site.running && (site.rights?.projectsWrite ?? false))
          IconButton(
            icon: const Icon(Icons.edit_outlined),
            tooltip: t('projects.edit'),
            onPressed: () => go(context, ProjectForm(project: id)),
          ),
      ],
      children: [
        Padding(
          padding: const EdgeInsets.only(bottom: 20),
          child: Wrap(
            spacing: 10,
            runSpacing: 10,
            children: [
              Press(
                t('schedule.title'),
                icon: Icons.calendar_month_outlined,
                onPressed: () => go(context, ScheduleScreen(project: id)),
              ),
              if (site.rights?.peopleWrite ?? false)
                Press(
                  t('attendance.title'),
                  icon: Icons.how_to_reg_outlined,
                  onPressed: () => go(context, AttendanceScreen(project: id)),
                ),
              if (site.works.has('timeline'))
                Press(
                  t('timeline.title'),
                  icon: Icons.photo_library_outlined,
                  onPressed: () => go(context, TimelineScreen(project: id)),
                ),
            ],
          ),
        ),
        if (site.works.has('dashboard'))
          Known(
            ask: (works) => works.figure('project', project: id),
            builder: (context, figure) => FigureView(figure),
          ),
        Padding(
          padding: const EdgeInsets.only(bottom: 24),
          child: Facts([
            (t('projects.client'), project.client),
            (t('projects.consultant'), project.consultant),
            (t('projects.starts'), project.startsOn == null ? null : t.date(project.startsOn!)),
            (t('projects.ends'), project.endsOn == null ? null : t.date(project.endsOn!)),
          ]),
        ),
        Section(
          title: t('app.menu_main'),
          child: AreaTiles(project: id),
        ),
        if (plans && site.works.has('templates'))
          Section(
            title: t('template.title'),
            note: t('template.note'),
            child: _made == null
                ? Known(
                    ask: (works) => works.templates(),
                    builder: (context, templates) => Press(
                      t('template.choose'),
                      onPressed: () => go(
                        context,
                        FormPage(
                          title: t('template.title'),
                          send: t('template.apply'),
                          values: {'starts': project.startsOn ?? dayOf(clock.now())},
                          fields: [
                            Field(
                              'template',
                              t('template.kind'),
                              kind: Input.choice,
                              options: [for (final one in templates.projects) (one.value, one.label)],
                            ),
                            Field('starts', t('template.starts'), kind: Input.date, hint: t('template.starts_hint')),
                          ],
                          onSend: (values) async {
                            final answer = await site.works.change(
                              (client) => client.applyTemplate(id, values, key: newId()),
                            );
                            if (mounted) {
                              setState(() => _made = answer.made);
                            }
                          },
                        ),
                      ),
                    ),
                  )
                : Notice(
                    t('template.made', {'n': _made!}),
                    tone: Tone.good,
                    actions: [Press(t('schedule.title'), onPressed: () => go(context, ScheduleScreen(project: id)))],
                  ),
          ),
        if ((site.rights?.planWrite ?? false) && site.works.has('handover'))
          Section(
            title: t('handover.title'),
            note: t('handover.note'),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: Press(t('handover.see'), onPressed: () => go(context, FigureScreen('handover', project: id))),
            ),
          ),
      ],
    );
  }
}
