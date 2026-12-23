// Made by tool/generate.dart. Do not change by hand.
// ignore_for_file: type=lint
part of 'client.dart';

/// Every address of the API. A refusal is thrown as [ApiError].
mixin Api {
  Future<T> call<T>(
    String method,
    String path,
    T Function(Object? data) read, {
    Json? body,
    Attachment? upload,
    Map<String, String> form,
    Map<String, Object?> query,
    String? key,
    bool open,
    bool signed,
  });
  Future<Uint8List> file(String path, {Map<String, Object?> query});
  Future<Upload> part(String path, Uint8List bytes);

  /// Lists and limits every app shares
  Future<AppConfig> appConfig() => call('GET', '/app/config', (data) => AppConfig(data as Json), open: true);

  /// Is there a newer app, and must it be installed
  Future<AppRelease> appRelease({required String platform, required int build}) => call(
    'GET',
    '/app/release',
    (data) => AppRelease(data as Json),
    query: {'platform': platform, 'build': build},
    open: true,
  );

  /// Change the code of the system browser into tokens. The request is signed with the device key.
  Future<Tokens> createTokens(Json body) =>
      call('POST', '/auth/token', (data) => Tokens(data as Json), body: body, open: true, signed: true);

  /// New tokens. The request is signed with the device key.
  Future<Tokens> refreshTokens(Json body) =>
      call('POST', '/auth/refresh', (data) => Tokens(data as Json), body: body, open: true, signed: true);

  /// End this app session
  Future<void> signOut() => call('POST', '/auth/logout', (data) => null);

  /// Who is signed in, in which company, and what the plan allows
  Future<Me> me() => call('GET', '/me', (data) => Me(data as Json));

  /// Language, digits and consent to use AI
  Future<User> updateMe(Json body) => call('PATCH', '/me', (data) => User(data as Json), body: body);

  /// Delete the account after 30 days, with the company when it belongs to this person.
  Future<User> requestAccountDeletion() => call('POST', '/me/deletion', (data) => User(data as Json));

  /// Keep the account, and the company.
  Future<User> cancelAccountDeletion() => call('DELETE', '/me/deletion', (data) => User(data as Json));

  /// Newest first
  Future<Notifications> notifications({String? cursor}) =>
      call('GET', '/notifications', (data) => Notifications(data as Json), query: {'cursor': cursor});

  /// Mark all as read
  Future<void> readAllNotifications() => call('POST', '/notifications/read', (data) => null);

  /// Mark one as read
  Future<Notification> readNotification(String notification) =>
      call('POST', '/notifications/$notification/read', (data) => Notification(data as Json));

  /// What changed since the cursor. Without one, a full copy. After BAD_CURSOR start again without one.
  Future<Changes> sync({String? cursor}) =>
      call('GET', '/sync', (data) => Changes(data as Json), query: {'cursor': cursor});

  /// Company and report design
  Future<Company> company() => call('GET', '/company', (data) => Company(data as Json));

  /// Change company details and report design
  Future<Company> updateCompany(Json body) => call('PATCH', '/company', (data) => Company(data as Json), body: body);

  /// People, and open invitations for the owner
  Future<Team> members() => call('GET', '/company/members', (data) => Team(data as Json));

  /// Change a role
  Future<Member> updateMember(String member, Json body) =>
      call('PATCH', '/company/members/$member', (data) => Member(data as Json), body: body);

  /// Remove a person
  Future<void> removeMember(String member) => call('DELETE', '/company/members/$member', (data) => null);

  /// Make an invitation link
  Future<InvitationWithLink> invite(Json body, {required String key}) =>
      call('POST', '/company/invitations', (data) => InvitationWithLink(data as Json), body: body, key: key);

  /// Cancel an invitation
  Future<void> cancelInvitation(String invitation) =>
      call('DELETE', '/company/invitations/$invitation', (data) => null);

  /// Phones and computers with the app
  Future<Devices> devices() => call('GET', '/company/devices', (data) => Devices(data as Json));

  /// Sign a device out and free its place
  Future<void> releaseDevice(String device) => call('DELETE', '/company/devices/$device', (data) => null);

  /// Logo, seal or signature. image is logo, seal, signature-prepared, signature-checked or signature-approved.
  Future<Uint8List> companyImage(String image) => this.file('/company/images/$image');

  /// Remove a logo, seal or signature
  Future<Company> removeCompanyImage(String image) =>
      call('DELETE', '/company/images/$image', (data) => Company(data as Json));

  /// Let GeckoX support read the logs for some hours. 0 ends it.
  Future<Company> allowSupport(Json body) =>
      call('POST', '/company/support', (data) => Company(data as Json), body: body);

  /// Delete the company after 30 days. confirm is its exact name.
  Future<Company> requestDeletion(Json body) =>
      call('POST', '/company/deletion', (data) => Company(data as Json), body: body);

  /// Keep the company
  Future<Company> cancelDeletion() => call('DELETE', '/company/deletion', (data) => Company(data as Json));

  /// The last ten exports
  Future<Exports> exports() => call('GET', '/exports', (data) => Exports(data as Json));

  /// Everything of the company as ZIP files
  Future<Export> createExport({required String key}) =>
      call('POST', '/exports', (data) => Export(data as Json), key: key);

  /// One ZIP file, counted from 1
  Future<Uint8List> exportFile(String export, int number) => this.file('/exports/$export/files/$number');

  /// Projects the person may see
  Future<Projects> projects({String? status, String? cursor}) =>
      call('GET', '/projects', (data) => Projects(data as Json), query: {'status': status, 'cursor': cursor});

  /// Open a project
  Future<Project> createProject(Json body, {required String key}) =>
      call('POST', '/projects', (data) => Project(data as Json), body: body, key: key);

  /// One project
  Future<Project> project(String project) => call('GET', '/projects/$project', (data) => Project(data as Json));

  /// Change or close a project
  Future<Project> updateProject(String project, Json body) =>
      call('PATCH', '/projects/$project', (data) => Project(data as Json), body: body);

  /// Who works in the project
  Future<Project> setProjectMembers(String project, Json body) =>
      call('PUT', '/projects/$project/members', (data) => Project(data as Json), body: body);

  /// Rows of the last log that a new day could start with
  Future<CarryForward?> carryForward(String project, {required String date}) => call(
    'GET',
    '/projects/$project/carry-forward',
    (data) => data == null ? null : CarryForward(data as Json),
    query: {'date': date},
  );

  /// Materials received and used in approved logs
  Future<Ledger> materialsLedger(String project, {String? from, String? to}) => call(
    'GET',
    '/projects/$project/materials-ledger',
    (data) => Ledger(data as Json),
    query: {'from': from, 'to': to},
  );

  /// A weekly report of at most 7 days or a monthly one of at most 31
  Future<Report> createSummaryReport(String project, Json body, {required String key}) =>
      call('POST', '/projects/$project/summary-reports', (data) => Report(data as Json), body: body, key: key);

  /// Newest day first
  Future<Logs> logs({String? projectId, String? from, String? to, String? authorId, String? status, String? cursor}) =>
      call(
        'GET',
        '/logs',
        (data) => Logs(data as Json),
        query: {
          'project_id': projectId,
          'from': from,
          'to': to,
          'author_id': authorId,
          'status': status,
          'cursor': cursor,
        },
      );

  /// Start the log of a day
  Future<Log> createLog(Json body, {required String key}) =>
      call('POST', '/logs', (data) => Log(data as Json), body: body, key: key);

  /// The whole log
  Future<Log> log(String log) => call('GET', '/logs/$log', (data) => Log(data as Json));

  /// Change the day, the summary, the weather or the notes
  Future<Log> updateLog(String log, Json body) => call('PATCH', '/logs/$log', (data) => Log(data as Json), body: body);

  /// Delete a log that was never approved
  Future<void> deleteLog(String log) => call('DELETE', '/logs/$log', (data) => null);

  /// Let the AI write the draft
  Future<Log> processLog(String log) => call('POST', '/logs/$log/process', (data) => Log(data as Json));

  /// Open the log for writing by hand, without the AI
  Future<Log> writeLog(String log) => call('POST', '/logs/$log/write', (data) => Log(data as Json));

  /// Send for approval
  Future<Log> submitLog(String log, Json body) =>
      call('POST', '/logs/$log/submit', (data) => Log(data as Json), body: body);

  /// Approve, which freezes a revision
  Future<Log> approveLog(String log, Json body) =>
      call('POST', '/logs/$log/approve', (data) => Log(data as Json), body: body);

  /// Open an approved log again
  Future<Log> reopenLog(String log, Json body) =>
      call('POST', '/logs/$log/reopen', (data) => Log(data as Json), body: body);

  /// Send back to the author with a note
  Future<Log> returnLog(String log, Json body) =>
      call('POST', '/logs/$log/return', (data) => Log(data as Json), body: body);

  /// Add a row. data has the fields of its section in /app/config.
  Future<Log> createItem(String log, Json body, {required String key}) =>
      call('POST', '/logs/$log/items', (data) => Log(data as Json), body: body, key: key);

  /// Order of the rows of a section
  Future<Log> orderItems(String log, Json body) =>
      call('PUT', '/logs/$log/items/order', (data) => Log(data as Json), body: body);

  /// Change a row or confirm it
  Future<Log> updateItem(String item, Json body) =>
      call('PATCH', '/items/$item', (data) => Log(data as Json), body: body);

  /// Delete a row
  Future<Log> deleteItem(String item) => call('DELETE', '/items/$item', (data) => Log(data as Json));

  /// Order of photos or recordings
  Future<Log> orderMedia(String log, Json body) =>
      call('PUT', '/logs/$log/media/order', (data) => Log(data as Json), body: body);

  /// A short message to send by hand
  Future<WhatsappSummary> whatsappSummary(String log, {required String lang, String? link}) => call(
    'GET',
    '/logs/$log/whatsapp-summary',
    (data) => WhatsappSummary(data as Json),
    query: {'lang': lang, 'link': link},
  );

  /// PDF reports of the log
  Future<LogReports> logReports(String log) => call('GET', '/logs/$log/reports', (data) => LogReports(data as Json));

  /// A PDF. Without an approved revision it carries a DRAFT mark.
  Future<Report> createReport(String log, Json body, {required String key}) =>
      call('POST', '/logs/$log/reports', (data) => Report(data as Json), body: body, key: key);

  /// Start sending a recording or a photo. The same file for the same log gives the same upload.
  Future<Upload> createUpload(Json body, {required String key}) =>
      call('POST', '/uploads', (data) => Upload(data as Json), body: body, key: key);

  /// Which parts have arrived
  Future<Upload> upload(String upload) => call('GET', '/uploads/$upload', (data) => Upload(data as Json));

  /// The bytes of one part, counted from 1
  Future<Upload> uploadPart(String upload, int number, Uint8List bytes) =>
      part('/uploads/$upload/parts/$number', bytes);

  /// Put the parts together
  Future<UploadedMedia> completeUpload(String upload) =>
      call('POST', '/uploads/$upload/complete', (data) => UploadedMedia(data as Json));

  /// The file itself
  Future<Uint8List> voiceFile(String voice) => this.file('/voice-notes/$voice/file');

  /// A short address for a player
  Future<FileLink> voiceLink(String voice) => call('GET', '/voice-notes/$voice/link', (data) => FileLink(data as Json));

  /// The file itself
  Future<Uint8List> photoFile(String photo, {String? size}) => this.file('/photos/$photo/file', query: {'size': size});

  /// A short address for a player
  Future<FileLink> photoLink(String photo, {String? size}) =>
      call('GET', '/photos/$photo/link', (data) => FileLink(data as Json), query: {'size': size});

  /// Correct what was heard
  Future<Log> updateVoice(String voice, Json body) =>
      call('PATCH', '/voice-notes/$voice', (data) => Log(data as Json), body: body);

  /// Delete a recording
  Future<Log> deleteVoice(String voice) => call('DELETE', '/voice-notes/$voice', (data) => Log(data as Json));

  /// Caption, kind and place in the report
  Future<Log> updatePhoto(String photo, Json body) =>
      call('PATCH', '/photos/$photo', (data) => Log(data as Json), body: body);

  /// Delete a photo
  Future<Log> deletePhoto(String photo) => call('DELETE', '/photos/$photo', (data) => Log(data as Json));

  /// State of a report
  Future<Report> report(String report) => call('GET', '/reports/$report', (data) => Report(data as Json));

  /// The PDF
  Future<Uint8List> reportFile(String report, {int? download}) =>
      this.file('/reports/$report/file', query: {'download': download});

  /// A short address for sharing the file
  Future<FileLink> reportLink(String report) => call('GET', '/reports/$report/link', (data) => FileLink(data as Json));

  /// Declare a report no longer valid. Its links stop.
  Future<Report> revokeReport(String report) => call('POST', '/reports/$report/revoke', (data) => Report(data as Json));

  /// Links for clients
  Future<ShareLinks> shareLinks(String report) =>
      call('GET', '/reports/$report/share-links', (data) => ShareLinks(data as Json));

  /// A link for a client
  Future<ShareLinkWithUrl> createShareLink(String report, Json body, {required String key}) =>
      call('POST', '/reports/$report/share-links', (data) => ShareLinkWithUrl(data as Json), body: body, key: key);

  /// End a link
  Future<ShareLink> revokeShareLink(String share) =>
      call('DELETE', '/share-links/$share', (data) => ShareLink(data as Json));

  /// Every kind of record with its fields, in the language of the reader
  Future<Kinds> kinds() => call('GET', '/kinds', (data) => Kinds(data as Json));

  /// Records of one kind, 50 at a time
  Future<Records> records({
    required String kind,
    String? projectId,
    String? status,
    String? from,
    String? to,
    String? q,
    String? partyId,
    String? refId,
    String? cursor,
  }) => call(
    'GET',
    '/records',
    (data) => Records(data as Json),
    query: {
      'kind': kind,
      'project_id': projectId,
      'status': status,
      'from': from,
      'to': to,
      'q': q,
      'party_id': partyId,
      'ref_id': refId,
      'cursor': cursor,
    },
  );

  /// A new record. "data" and "lines" hold the fields of its kind.
  Future<Record> createRecord(Json body, {required String key}) =>
      call('POST', '/records', (data) => Record(data as Json), body: body, key: key);

  /// Short names for choosing a record in a form
  Future<Choices> choices({required String kinds, String? projectId, String? q, String? type}) => call(
    'GET',
    '/choices',
    (data) => Choices(data as Json),
    query: {'kinds': kinds, 'project_id': projectId, 'q': q, 'type': type},
  );

  /// A new form with what is known already. Nothing is saved.
  Future<Prefill> prefill({
    required String kind,
    String? projectId,
    String? fromId,
    String? template,
    String? language,
  }) => call(
    'GET',
    '/prefill',
    (data) => Prefill(data as Json),
    query: {'kind': kind, 'project_id': projectId, 'from_id': fromId, 'template': template, 'language': language},
  );

  /// One record with its lines and files
  Future<Record> record(String record) => call('GET', '/records/$record', (data) => Record(data as Json));

  /// Change a record. Fields that are not sent stay as they are.
  Future<Record> updateRecord(String record, Json body) =>
      call('PATCH', '/records/$record', (data) => Record(data as Json), body: body);

  /// Take a record away. Its history stays.
  Future<void> deleteRecord(String record, Json body) => call('DELETE', '/records/$record', (data) => null, body: body);

  /// Take a record to its next step, such as approved or paid
  Future<Record> moveRecord(String record, Json body) =>
      call('POST', '/records/$record/move', (data) => Record(data as Json), body: body);

  /// Who changed what
  Future<RecordHistory> recordHistory(String record) =>
      call('GET', '/records/$record/history', (data) => RecordHistory(data as Json));

  /// The bill, voucher or letter as a PDF
  Future<Uint8List> recordPdf(String record, {String? language}) =>
      this.file('/records/$record/pdf', query: {'language': language});

  /// Add a photo or a PDF
  Future<Record> addRecordFile(String record, Attachment upload, {required String key}) =>
      call('POST', '/records/$record/files', (data) => Record(data as Json), upload: upload, key: key);

  /// A photo or a PDF of a record
  Future<Uint8List> recordFile(String file) => this.file('/record-files/$file');

  /// Take a file away
  Future<Record> deleteRecordFile(String file) => call('DELETE', '/record-files/$file', (data) => Record(data as Json));

  /// Every dashboard and report this person may open
  Future<Figures> figures() => call('GET', '/figures', (data) => Figures(data as Json));

  /// A dashboard or report as cards, charts and tables
  Future<Figure> figure(String name, {String? projectId, String? from, String? to, String? subjectId}) => call(
    'GET',
    '/figures/$name',
    (data) => Figure(data as Json),
    query: {'project_id': projectId, 'from': from, 'to': to, 'subject_id': subjectId},
  );

  /// The same as a PDF, Excel or CSV file
  Future<Uint8List> figureFile(
    String name, {
    required String format,
    String? language,
    String? projectId,
    String? from,
    String? to,
    String? subjectId,
  }) => this.file(
    '/figures/$name/file',
    query: {
      'format': format,
      'language': language,
      'project_id': projectId,
      'from': from,
      'to': to,
      'subject_id': subjectId,
    },
  );

  /// Records of one kind as an Excel file
  Future<Uint8List> recordsFile({
    required String kind,
    String? projectId,
    String? status,
    String? from,
    String? to,
    String? q,
    String? partyId,
    String? refId,
  }) => this.file(
    '/records-file',
    query: {
      'kind': kind,
      'project_id': projectId,
      'status': status,
      'from': from,
      'to': to,
      'q': q,
      'party_id': partyId,
      'ref_id': refId,
    },
  );

  /// The books of a period as a file for Tally
  Future<Uint8List> tally({required String from, required String to}) =>
      this.file('/books/tally', query: {'from': from, 'to': to});

  /// Everything of a finished project in ZIP files. The report "handover" says how many parts there are.
  Future<Uint8List> handover(String project, {int? part, String? language}) =>
      this.file('/projects/$project/handover', query: {'part': part, 'language': language});

  /// Ready plans and ready checklists
  Future<Templates> templates() => call('GET', '/templates', (data) => Templates(data as Json));

  /// Fill an empty schedule with a ready plan
  Future<ApplyTemplate> applyTemplate(String project, Json body, {required String key}) =>
      call('POST', '/projects/$project/template', (data) => ApplyTemplate(data as Json), body: body, key: key);

  /// What is in an Excel or CSV file with a BOQ. Nothing is saved.
  Future<ReadBoq> readBoq(Attachment upload) =>
      call('POST', '/boq/read', (data) => ReadBoq(data as Json), upload: upload);

  /// Save rows of a BOQ, at most 500 at a time
  Future<ImportBoq> importBoq(String project, Json body, {required String key}) =>
      call('POST', '/projects/$project/boq', (data) => ImportBoq(data as Json), body: body, key: key);

  /// Read the photo of a receipt or delivery note into a new form. Nothing is saved.
  Future<ReadPaper> readPaper(Attachment upload, {required String kind}) =>
      call('POST', '/papers/read', (data) => ReadPaper(data as Json), upload: upload, form: {'kind': kind});

  /// Photos of a project by date, oldest first, 60 at a time
  Future<Timeline> timeline({required String projectId, String? from, String? to, String? category, String? cursor}) =>
      call(
        'GET',
        '/timeline',
        (data) => Timeline(data as Json),
        query: {'project_id': projectId, 'from': from, 'to': to, 'category': category, 'cursor': cursor},
      );

  /// What was drawn on a photo
  Future<PhotoMarks> photoMarks(String photo) =>
      call('GET', '/photos/$photo/marks', (data) => PhotoMarks(data as Json));

  /// Keep a marked copy. The photo itself never changes.
  Future<Photo> markPhoto(String photo, Attachment upload, {required String shapes}) =>
      call('POST', '/photos/$photo/marks', (data) => Photo(data as Json), upload: upload, form: {'shapes': shapes});

  /// Take the marked copy away
  Future<Photo> unmarkPhoto(String photo) => call('DELETE', '/photos/$photo/marks', (data) => Photo(data as Json));

  /// The marked copy
  Future<Uint8List> markedPhoto(String photo) => this.file('/photos/$photo/marked');

  /// The weather of a site by day, from a forecast model
  Future<Weather> weather({required String projectId, required String from, required String to}) => call(
    'GET',
    '/weather',
    (data) => Weather(data as Json),
    query: {'project_id': projectId, 'from': from, 'to': to},
  );
}

extension type const KindFieldOptionsItem(Json json) {
  String get value => json['value'] as String;
  String get label => json['label'] as String;
}

extension type const KindField(Json json) {
  String get name => json['name'] as String;
  String get type => json['type'] as String;
  String get label => json['label'] as String;
  bool get required => json['required'] as bool;
  bool get computed => json['computed'] as bool;
  List<KindFieldOptionsItem>? get options =>
      json['options'] == null ? null : [for (final one in json['options'] as List) KindFieldOptionsItem(one as Json)];
  List<String>? get kinds => json['kinds'] == null ? null : [for (final one in json['kinds'] as List) one as String];
  String? get hint => json['hint'] as String?;
}

extension type const KindLinesItem(Json json) {
  String get name => json['name'] as String;
  String get label => json['label'] as String;
  List<KindField> get fields => [for (final one in json['fields'] as List) KindField(one as Json)];
}

extension type const KindStatusesItem(Json json) {
  String get value => json['value'] as String;
  String get label => json['label'] as String;
}

extension type const Kind(Json json) {
  String get name => json['name'] as String;
  String get label => json['label'] as String;
  String get many => json['many'] as String;
  String? get note => json['note'] as String?;
  String get area => json['area'] as String;
  String get plan => json['plan'] as String;
  String get scope => json['scope'] as String;
  bool get see => json['see'] as bool;
  bool get write => json['write'] as bool;
  List<KindField> get fields => [for (final one in json['fields'] as List) KindField(one as Json)];
  List<KindLinesItem> get lines => [for (final one in json['lines'] as List) KindLinesItem(one as Json)];
  bool get files => json['files'] as bool;
  bool get pdf => json['pdf'] as bool;
  bool get signature => json['signature'] as bool;
  String? get date => json['date'] as String?;
  String? get due => json['due'] as String?;
  List<KindStatusesItem> get statuses => [for (final one in json['statuses'] as List) KindStatusesItem(one as Json)];
}

extension type const RecordLineProject(Json json) {
  String get id => json['id'] as String;
  String get code => json['code'] as String;
  String get name => json['name'] as String;
}

extension type const RecordLineCreatedBy(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
}

extension type const RecordLine(Json json) {
  String get id => json['id'] as String;
  String get kind => json['kind'] as String;
  String get number => json['number'] as String;
  String get title => json['title'] as String;
  String get status => json['status'] as String;
  String get statusLabel => json['status_label'] as String;
  RecordLineProject? get project => json['project'] == null ? null : RecordLineProject(json['project'] as Json);
  String? get date => json['date'] as String?;
  String? get due => json['due'] as String?;
  num? get amount => json['amount'] as num?;
  Json get data => json['data'] as Json;
  Json get refs => json['refs'] as Json;
  int get lockVersion => (json['lock_version'] as num).toInt();
  RecordLineCreatedBy? get createdBy =>
      json['created_by'] == null ? null : RecordLineCreatedBy(json['created_by'] as Json);
  String get createdAt => json['created_at'] as String;
  String get updatedAt => json['updated_at'] as String;
}

extension type const RecordFile(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String get mime => json['mime'] as String;
  int get bytes => (json['bytes'] as num).toInt();
  String get createdAt => json['created_at'] as String;
}

extension type const RecordProject(Json json) {
  String get id => json['id'] as String;
  String get code => json['code'] as String;
  String get name => json['name'] as String;
}

extension type const RecordCreatedBy(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
}

extension type const RecordDecidedBy(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
}

extension type const RecordCanStepsItem(Json json) {
  String get value => json['value'] as String;
  String get label => json['label'] as String;
  bool get decides => json['decides'] as bool;
}

extension type const RecordCan(Json json) {
  bool get change => json['change'] as bool;
  bool get files => json['files'] as bool;
  List<RecordCanStepsItem> get steps => [for (final one in json['steps'] as List) RecordCanStepsItem(one as Json)];
}

extension type const Record(Json json) {
  String get id => json['id'] as String;
  String get kind => json['kind'] as String;
  String get number => json['number'] as String;
  String get title => json['title'] as String;
  String get status => json['status'] as String;
  String get statusLabel => json['status_label'] as String;
  RecordProject? get project => json['project'] == null ? null : RecordProject(json['project'] as Json);
  String? get date => json['date'] as String?;
  String? get due => json['due'] as String?;
  num? get amount => json['amount'] as num?;
  Json get data => json['data'] as Json;
  Json get refs => json['refs'] as Json;
  int get lockVersion => (json['lock_version'] as num).toInt();
  RecordCreatedBy? get createdBy => json['created_by'] == null ? null : RecordCreatedBy(json['created_by'] as Json);
  String get createdAt => json['created_at'] as String;
  String get updatedAt => json['updated_at'] as String;
  Json get lines => json['lines'] as Json;
  List<RecordFile> get files => [for (final one in json['files'] as List) RecordFile(one as Json)];
  RecordDecidedBy? get decidedBy => json['decided_by'] == null ? null : RecordDecidedBy(json['decided_by'] as Json);
  String? get decidedAt => json['decided_at'] as String?;
  String? get checkedBy => json['checked_by'] as String?;
  RecordCan get can => RecordCan(json['can'] as Json);
}

extension type const RecordEventChangesItem(Json json) {
  String get field => json['field'] as String;
  String get type => json['type'] as String;
  Object? get old => json['old'];
  Object? get fresh => json['new'];
}

extension type const RecordEvent(Json json) {
  String get id => json['id'] as String;
  String get recordId => json['record_id'] as String;
  String get kind => json['kind'] as String;
  String get label => json['label'] as String;
  String get action => json['action'] as String;
  String? get by => json['by'] as String?;
  String? get note => json['note'] as String?;
  List<RecordEventChangesItem> get changes => [
    for (final one in json['changes'] as List) RecordEventChangesItem(one as Json),
  ];
  String get createdAt => json['created_at'] as String;
}

extension type const FigureWords(Json json) {
  Json get pick => json['pick'] as Json;
  Json get status => json['status'] as Json;
}

extension type const FigureCardsItem(Json json) {
  String get label => json['label'] as String;
  Object? get value => json['value'];
  String get type => json['type'] as String;
  String? get tone => json['tone'] as String?;
  String? get href => json['href'] as String?;
}

extension type const FigureChartsItemSeriesItem(Json json) {
  String get label => json['label'] as String;
  List<num?> get values => [for (final one in json['values'] as List) one as num?];
}

extension type const FigureChartsItem(Json json) {
  String get title => json['title'] as String;
  String get type => json['type'] as String;
  List<String> get labels => [for (final one in json['labels'] as List) one as String];
  String? get unit => json['unit'] as String?;
  List<FigureChartsItemSeriesItem> get series => [
    for (final one in json['series'] as List) FigureChartsItemSeriesItem(one as Json),
  ];
}

extension type const FigureTablesItemColumnsItem(Json json) {
  String get key => json['key'] as String;
  String get label => json['label'] as String;
  String get type => json['type'] as String;
}

extension type const FigureTablesItem(Json json) {
  String? get title => json['title'] as String?;
  List<FigureTablesItemColumnsItem> get columns => [
    for (final one in json['columns'] as List) FigureTablesItemColumnsItem(one as Json),
  ];
  List<Json> get rows => [for (final one in json['rows'] as List) one as Json];
  Json? get total => json['total'] as Json?;
}

extension type const Figure(Json json) {
  FigureWords get words => FigureWords(json['words'] as Json);
  String get name => json['name'] as String;
  String get title => json['title'] as String;
  String? get projectId => json['project_id'] as String?;
  bool get wide => json['wide'] as bool;
  String? get subtitle => json['subtitle'] as String?;
  String? get note => json['note'] as String?;
  String get from => json['from'] as String;
  String get to => json['to'] as String;
  List<FigureCardsItem> get cards => [for (final one in json['cards'] as List) FigureCardsItem(one as Json)];
  List<FigureChartsItem> get charts => [for (final one in json['charts'] as List) FigureChartsItem(one as Json)];
  List<FigureTablesItem> get tables => [for (final one in json['tables'] as List) FigureTablesItem(one as Json)];
}

extension type const WorkDone(Json json) {
  String get activity => json['activity'] as String;
  String? get location => json['location'] as String?;
  num? get quantity => json['quantity'] as num?;
  String? get unit => json['unit'] as String?;
  num? get progressPercent => json['progress_percent'] as num?;
  String? get status => json['status'] as String?;
}

extension type const Manpower(Json json) {
  String get trade => json['trade'] as String;
  int? get count => (json['count'] as num?)?.toInt();
  num? get hours => json['hours'] as num?;
  String? get contractor => json['contractor'] as String?;
}

extension type const Equipment(Json json) {
  String get name => json['name'] as String;
  int? get count => (json['count'] as num?)?.toInt();
  num? get hours => json['hours'] as num?;
  String? get condition => json['condition'] as String?;
}

extension type const Material(Json json) {
  String get name => json['name'] as String;
  num? get received => json['received'] as num?;
  num? get used => json['used'] as num?;
  String? get unit => json['unit'] as String?;
  String? get supplier => json['supplier'] as String?;
  String? get note => json['note'] as String?;
}

extension type const Issue(Json json) {
  String? get type => json['type'] as String?;
  String get description => json['description'] as String;
  String? get impact => json['impact'] as String?;
  String? get action => json['action'] as String?;
  String? get owner => json['owner'] as String?;
  bool get resolved => json['resolved'] as bool;
}

extension type const Safety(Json json) {
  String? get type => json['type'] as String?;
  String get description => json['description'] as String;
  String? get action => json['action'] as String?;
}

extension type const Visitor(Json json) {
  String get name => json['name'] as String;
  String? get organisation => json['organisation'] as String?;
  String? get purpose => json['purpose'] as String?;
  String? get instruction => json['instruction'] as String?;
}

extension type const NextDay(Json json) {
  String get plan => json['plan'] as String;
  String? get needs => json['needs'] as String?;
}

extension type const ItemSource(Json json) {
  String get type => json['type'] as String;
  String? get id => json['id'] as String?;
  int? get startMs => (json['start_ms'] as num?)?.toInt();
  int? get endMs => (json['end_ms'] as num?)?.toInt();
}

extension type const WorkDoneItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  WorkDone get data => WorkDone(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const ManpowerItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  Manpower get data => Manpower(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const EquipmentItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  Equipment get data => Equipment(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const MaterialItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  Material get data => Material(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const IssueItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  Issue get data => Issue(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const SafetyItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  Safety get data => Safety(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const VisitorItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  Visitor get data => Visitor(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const NextDayItem(Json json) {
  String get id => json['id'] as String;
  String get section => json['section'] as String;
  int get position => (json['position'] as num).toInt();
  NextDay get data => NextDay(json['data'] as Json);
  ItemSource get source => ItemSource(json['source'] as Json);
  String? get spoken => json['spoken'] as String?;
  num? get confidence => json['confidence'] as num?;
  bool get needsCheck => json['needs_check'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const Person(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
}

extension type const ProjectName(Json json) {
  String get id => json['id'] as String;
  String get code => json['code'] as String;
  String get nameBn => json['name_bn'] as String;
  String? get nameEn => json['name_en'] as String?;
}

extension type const User(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String get email => json['email'] as String;
  String get locale => json['locale'] as String;
  String get digits => json['digits'] as String;
  bool get aiConsent => json['ai_consent'] as bool;
  String? get deleteRequestedAt => json['delete_requested_at'] as String?;
}

extension type const Usage(Json json) {
  int get used => (json['used'] as num).toInt();
  int? get limit => (json['limit'] as num?)?.toInt();
  bool get warn => json['warn'] as bool;
  bool get full => json['full'] as bool;
}

extension type const AccessUsage(Json json) {
  Usage get aiLogs => Usage(json['ai_logs'] as Json);
  Usage get voiceMinutes => Usage(json['voice_minutes'] as Json);
  Usage get storageMb => Usage(json['storage_mb'] as Json);
  Usage get users => Usage(json['users'] as Json);
  Usage get projects => Usage(json['projects'] as Json);
  Usage get mobileDevices => Usage(json['mobile_devices'] as Json);
  Usage get desktopDevices => Usage(json['desktop_devices'] as Json);
}

extension type const Access(Json json) {
  String get state => json['state'] as String;
  String? get plan => json['plan'] as String?;
  String? get planName => json['plan_name'] as String?;
  bool get trial => json['trial'] as bool;
  String? get endsAt => json['ends_at'] as String?;
  String? get graceUntil => json['grace_until'] as String?;
  List<String> get platforms => [for (final one in json['platforms'] as List) one as String];
  bool get summaryReports => json['summary_reports'] as bool;
  bool get hideGeckoxMark => json['hide_geckox_mark'] as bool;
  String get ai => json['ai'] as String;
  bool get aiFree => json['ai_free'] as bool;
  AccessUsage get usage => AccessUsage(json['usage'] as Json);
  int? get photosPerLog => (json['photos_per_log'] as num?)?.toInt();
  Json get parts => json['parts'] as Json;
  String? get resetsAt => json['resets_at'] as String?;
}

extension type const MeCompanyRights(Json json) {
  bool get companyManage => json['company.manage'] as bool;
  bool get projectsWrite => json['projects.write'] as bool;
  bool get logsWrite => json['logs.write'] as bool;
  bool get logsApprove => json['logs.approve'] as bool;
  bool get summariesCreate => json['summaries.create'] as bool;
  bool get read => json['read'] as bool;
  bool get moneySee => json['money.see'] as bool;
  bool get moneyApprove => json['money.approve'] as bool;
  bool get recordsApprove => json['records.approve'] as bool;
  bool get planWrite => json['plan.write'] as bool;
  bool get siteWrite => json['site.write'] as bool;
  bool get peopleWrite => json['people.write'] as bool;
  bool get storeWrite => json['store.write'] as bool;
  bool get storeSee => json['store.see'] as bool;
  bool get partyWrite => json['party.write'] as bool;
}

extension type const MeCompany(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String get role => json['role'] as String;
  MeCompanyRights get rights => MeCompanyRights(json['rights'] as Json);
}

extension type const MeCompaniesItem(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String get role => json['role'] as String;
}

extension type const Me(Json json) {
  User get user => User(json['user'] as Json);
  MeCompany get company => MeCompany(json['company'] as Json);
  List<MeCompaniesItem> get companies => [for (final one in json['companies'] as List) MeCompaniesItem(one as Json)];
  Access get access => Access(json['access'] as Json);
  int get unreadNotificationsCount => (json['unread_notifications_count'] as num).toInt();
}

extension type const Tokens(Json json) {
  String get tokenType => json['token_type'] as String;
  String get accessToken => json['access_token'] as String;
  int get expiresIn => (json['expires_in'] as num).toInt();
  String get refreshToken => json['refresh_token'] as String;
  String get deviceId => json['device_id'] as String;
}

extension type const Notification(Json json) {
  String get id => json['id'] as String;
  String get type => json['type'] as String;
  String get textBn => json['text_bn'] as String;
  String get textEn => json['text_en'] as String;
  String? get logId => json['log_id'] as String?;
  String? get recordId => json['record_id'] as String?;
  String? get readAt => json['read_at'] as String?;
  String get createdAt => json['created_at'] as String;
}

extension type const Signatory(Json json) {
  String get slot => json['slot'] as String;
  String? get name => json['name'] as String?;
  String? get title => json['title'] as String?;
  bool get hasSignature => json['has_signature'] as bool;
}

extension type const Company(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String? get nameBn => json['name_bn'] as String?;
  String? get nameEn => json['name_en'] as String?;
  String? get addressBn => json['address_bn'] as String?;
  String? get addressEn => json['address_en'] as String?;
  String? get phone => json['phone'] as String?;
  String? get email => json['email'] as String?;
  String get color => json['color'] as String;
  String get reportLanguage => json['report_language'] as String;
  String get reportDigits => json['report_digits'] as String;
  bool get photoDateStamp => json['photo_date_stamp'] as bool;
  String? get footer => json['footer'] as String?;
  int get lockVersion => (json['lock_version'] as num).toInt();
  bool get hasLogo => json['has_logo'] as bool;
  bool get hasSeal => json['has_seal'] as bool;
  List<Signatory> get signatories => [for (final one in json['signatories'] as List) Signatory(one as Json)];
  String? get supportUntil => json['support_until'] as String?;
  String? get deleteRequestedAt => json['delete_requested_at'] as String?;
}

extension type const Member(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String get email => json['email'] as String;
  String get role => json['role'] as String;
  bool get canApprove => json['can_approve'] as bool;
  bool get canMoney => json['can_money'] as bool;
}

extension type const Invitation(Json json) {
  String get id => json['id'] as String;
  String get email => json['email'] as String;
  String get role => json['role'] as String;
  String get expiresAt => json['expires_at'] as String;
}

extension type const InvitationWithLink(Json json) {
  String get id => json['id'] as String;
  String get email => json['email'] as String;
  String get role => json['role'] as String;
  String get expiresAt => json['expires_at'] as String;
  String get link => json['link'] as String;
}

extension type const Team(Json json) {
  List<Member> get members => [for (final one in json['members'] as List) Member(one as Json)];
  List<Invitation> get invitations => [for (final one in json['invitations'] as List) Invitation(one as Json)];
}

extension type const Device(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String get platform => json['platform'] as String;
  String? get appVersion => json['app_version'] as String?;
  Person get user => Person(json['user'] as Json);
  String? get lastSeenAt => json['last_seen_at'] as String?;
}

extension type const ExportFilesItem(Json json) {
  String get name => json['name'] as String;
  int get bytes => (json['bytes'] as num).toInt();
}

extension type const Export(Json json) {
  String get id => json['id'] as String;
  String get status => json['status'] as String;
  List<ExportFilesItem> get files => [for (final one in json['files'] as List) ExportFilesItem(one as Json)];
  String? get expiresAt => json['expires_at'] as String?;
  String get createdAt => json['created_at'] as String;
}

extension type const Project(Json json) {
  String get id => json['id'] as String;
  String get code => json['code'] as String;
  String get nameBn => json['name_bn'] as String;
  String? get nameEn => json['name_en'] as String?;
  String? get client => json['client'] as String?;
  String? get consultant => json['consultant'] as String?;
  String? get location => json['location'] as String?;
  String? get startsOn => json['starts_on'] as String?;
  String? get endsOn => json['ends_on'] as String?;
  String get status => json['status'] as String;
  num? get latitude => json['latitude'] as num?;
  num? get longitude => json['longitude'] as num?;
  List<String> get glossaryTerms => [for (final one in json['glossary_terms'] as List) one as String];
  List<String> get memberIds => [for (final one in json['member_ids'] as List) one as String];
  int get lockVersion => (json['lock_version'] as num).toInt();
  String get updatedAt => json['updated_at'] as String;
}

extension type const LedgerMaterialsItem(Json json) {
  String get name => json['name'] as String;
  String? get unit => json['unit'] as String?;
  num? get received => json['received'] as num?;
  num? get used => json['used'] as num?;
  int get days => (json['days'] as num).toInt();
  String get lastDate => json['last_date'] as String;
  num? get balance => json['balance'] as num?;
}

extension type const Ledger(Json json) {
  String get from => json['from'] as String;
  String get to => json['to'] as String;
  int get logs => (json['logs'] as num).toInt();
  int get notApproved => (json['not_approved'] as num).toInt();
  List<LedgerMaterialsItem> get materials => [
    for (final one in json['materials'] as List) LedgerMaterialsItem(one as Json),
  ];
}

extension type const LogLine(Json json) {
  String get id => json['id'] as String;
  ProjectName get project => ProjectName(json['project'] as Json);
  int get number => (json['number'] as num).toInt();
  String get date => json['date'] as String;
  String get shift => json['shift'] as String;
  String get logType => json['log_type'] as String;
  String? get noWorkReason => json['no_work_reason'] as String?;
  String get status => json['status'] as String;
  int get revision => (json['revision'] as num).toInt();
  String get language => json['language'] as String;
  String? get summaryBn => json['summary_bn'] as String?;
  String? get summaryEn => json['summary_en'] as String?;
  String? get problem => json['problem'] as String?;
  int get lockVersion => (json['lock_version'] as num).toInt();
  Person? get author => json['author'] == null ? null : Person(json['author'] as Json);
  String? get approvedAt => json['approved_at'] as String?;
  String get updatedAt => json['updated_at'] as String;
}

extension type const Photo(Json json) {
  String get id => json['id'] as String;
  String get logId => json['log_id'] as String;
  int get position => (json['position'] as num).toInt();
  String? get captionBn => json['caption_bn'] as String?;
  String? get captionEn => json['caption_en'] as String?;
  String? get category => json['category'] as String?;
  String? get relatedSection => json['related_section'] as String?;
  bool get includeInReport => json['include_in_report'] as bool;
  bool get needsCheck => json['needs_check'] as bool;
  num? get confidence => json['confidence'] as num?;
  String? get takenAt => json['taken_at'] as String?;
  String? get takenFrom => json['taken_from'] as String?;
  int get width => (json['width'] as num).toInt();
  int get height => (json['height'] as num).toInt();
  int get bytes => (json['bytes'] as num).toInt();
  bool get marked => json['marked'] as bool;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const VoiceNoteSegmentsItem(Json json) {
  int get startMs => (json['start_ms'] as num).toInt();
  int get endMs => (json['end_ms'] as num).toInt();
  String get text => json['text'] as String;
}

extension type const VoiceNote(Json json) {
  String get id => json['id'] as String;
  String get logId => json['log_id'] as String;
  int get position => (json['position'] as num).toInt();
  int get durationMs => (json['duration_ms'] as num).toInt();
  int get bytes => (json['bytes'] as num).toInt();
  bool get hasAudio => json['has_audio'] as bool;
  String? get language => json['language'] as String?;
  String? get transcript => json['transcript'] as String?;
  List<VoiceNoteSegmentsItem> get segments => [
    for (final one in json['segments'] as List) VoiceNoteSegmentsItem(one as Json),
  ];
  bool get transcriptEdited => json['transcript_edited'] as bool;
  String? get recordedAt => json['recorded_at'] as String?;
  int get lockVersion => (json['lock_version'] as num).toInt();
}

extension type const ProgressStepsItem(Json json) {
  String get step => json['step'] as String;
  int get done => (json['done'] as num).toInt();
  int get total => (json['total'] as num).toInt();
  String get state => json['state'] as String;
}

extension type const Progress(Json json) {
  List<ProgressStepsItem> get steps => [for (final one in json['steps'] as List) ProgressStepsItem(one as Json)];
  String? get waitingFor => json['waiting_for'] as String?;
}

extension type const LogItems(Json json) {
  List<WorkDoneItem> get workDone => [for (final one in json['work_done'] as List) WorkDoneItem(one as Json)];
  List<ManpowerItem> get manpower => [for (final one in json['manpower'] as List) ManpowerItem(one as Json)];
  List<EquipmentItem> get equipment => [for (final one in json['equipment'] as List) EquipmentItem(one as Json)];
  List<MaterialItem> get materials => [for (final one in json['materials'] as List) MaterialItem(one as Json)];
  List<IssueItem> get issues => [for (final one in json['issues'] as List) IssueItem(one as Json)];
  List<SafetyItem> get safety => [for (final one in json['safety'] as List) SafetyItem(one as Json)];
  List<VisitorItem> get visitors => [for (final one in json['visitors'] as List) VisitorItem(one as Json)];
  List<NextDayItem> get nextDay => [for (final one in json['next_day'] as List) NextDayItem(one as Json)];
}

extension type const Log(Json json) {
  String get id => json['id'] as String;
  ProjectName get project => ProjectName(json['project'] as Json);
  int get number => (json['number'] as num).toInt();
  String get date => json['date'] as String;
  String get shift => json['shift'] as String;
  String get logType => json['log_type'] as String;
  String? get noWorkReason => json['no_work_reason'] as String?;
  String get status => json['status'] as String;
  int get revision => (json['revision'] as num).toInt();
  String get language => json['language'] as String;
  String? get summaryBn => json['summary_bn'] as String?;
  String? get summaryEn => json['summary_en'] as String?;
  String? get problem => json['problem'] as String?;
  int get lockVersion => (json['lock_version'] as num).toInt();
  Person? get author => json['author'] == null ? null : Person(json['author'] as Json);
  String? get approvedAt => json['approved_at'] as String?;
  String get updatedAt => json['updated_at'] as String;
  String? get weather => json['weather'] as String?;
  String? get weatherNote => json['weather_note'] as String?;
  num? get hoursLost => json['hours_lost'] as num?;
  String? get captureNotes => json['capture_notes'] as String?;
  String? get returnNote => json['return_note'] as String?;
  int get processCount => (json['process_count'] as num).toInt();
  List<String> get openQuestions => [for (final one in json['open_questions'] as List) one as String];
  String? get carriedFrom => json['carried_from'] as String?;
  Person? get submittedBy => json['submitted_by'] == null ? null : Person(json['submitted_by'] as Json);
  String? get submittedAt => json['submitted_at'] as String?;
  Person? get approvedBy => json['approved_by'] == null ? null : Person(json['approved_by'] as Json);
  LogItems get items => LogItems(json['items'] as Json);
  List<Photo> get photos => [for (final one in json['photos'] as List) Photo(one as Json)];
  List<VoiceNote> get voiceNotes => [for (final one in json['voice_notes'] as List) VoiceNote(one as Json)];
  Progress? get progress => json['progress'] == null ? null : Progress(json['progress'] as Json);
}

extension type const Upload(Json json) {
  String get id => json['id'] as String;
  String get logId => json['log_id'] as String;
  String get kind => json['kind'] as String;
  int get bytes => (json['bytes'] as num).toInt();
  int get partBytes => (json['part_bytes'] as num).toInt();
  int get parts => (json['parts'] as num).toInt();
  List<int> get received => [for (final one in json['received'] as List) (one as num).toInt()];
  String get status => json['status'] as String;
  String? get mediaId => json['media_id'] as String?;
  String get expiresAt => json['expires_at'] as String;
}

extension type const UploadedMedia(Json json) {
  String get kind => json['kind'] as String;
  Photo? get photo => json['photo'] == null ? null : Photo(json['photo'] as Json);
  VoiceNote? get voiceNote => json['voice_note'] == null ? null : VoiceNote(json['voice_note'] as Json);
}

extension type const Report(Json json) {
  String get id => json['id'] as String;
  String get projectId => json['project_id'] as String;
  String? get logId => json['log_id'] as String?;
  String get type => json['type'] as String;
  String get language => json['language'] as String;
  int get revision => (json['revision'] as num).toInt();
  String get from => json['from'] as String;
  String get to => json['to'] as String;
  bool get draft => json['draft'] as bool;
  String get status => json['status'] as String;
  String? get problem => json['problem'] as String?;
  bool get translated => json['translated'] as bool;
  String get fileName => json['file_name'] as String;
  int? get bytes => (json['bytes'] as num?)?.toInt();
  int? get pages => (json['pages'] as num?)?.toInt();
  String? get verifyUrl => json['verify_url'] as String?;
  String? get revokedAt => json['revoked_at'] as String?;
  String get createdAt => json['created_at'] as String;
}

extension type const ShareLinkAcknowledgementsItem(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String? get organisation => json['organisation'] as String?;
  String? get note => json['note'] as String?;
  String get createdAt => json['created_at'] as String;
}

extension type const ShareLink(Json json) {
  String get id => json['id'] as String;
  String get reportId => json['report_id'] as String;
  String get expiresAt => json['expires_at'] as String;
  String? get revokedAt => json['revoked_at'] as String?;
  bool get works => json['works'] as bool;
  int get views => (json['views'] as num).toInt();
  String get createdAt => json['created_at'] as String;
  List<ShareLinkAcknowledgementsItem> get acknowledgements => [
    for (final one in json['acknowledgements'] as List) ShareLinkAcknowledgementsItem(one as Json),
  ];
}

extension type const ShareLinkWithUrlAcknowledgementsItem(Json json) {
  String get id => json['id'] as String;
  String get name => json['name'] as String;
  String? get organisation => json['organisation'] as String?;
  String? get note => json['note'] as String?;
  String get createdAt => json['created_at'] as String;
}

extension type const ShareLinkWithUrl(Json json) {
  String get id => json['id'] as String;
  String get reportId => json['report_id'] as String;
  String get expiresAt => json['expires_at'] as String;
  String? get revokedAt => json['revoked_at'] as String?;
  bool get works => json['works'] as bool;
  int get views => (json['views'] as num).toInt();
  String get createdAt => json['created_at'] as String;
  List<ShareLinkWithUrlAcknowledgementsItem> get acknowledgements => [
    for (final one in json['acknowledgements'] as List) ShareLinkWithUrlAcknowledgementsItem(one as Json),
  ];
  String get url => json['url'] as String;
}

extension type const FileLink(Json json) {
  String get url => json['url'] as String;
  String get expiresAt => json['expires_at'] as String;
}

extension type const AppConfigSections(Json json) {
  List<FieldRule> get workDone => [for (final one in json['work_done'] as List) FieldRule(one as Json)];
  List<FieldRule> get manpower => [for (final one in json['manpower'] as List) FieldRule(one as Json)];
  List<FieldRule> get equipment => [for (final one in json['equipment'] as List) FieldRule(one as Json)];
  List<FieldRule> get materials => [for (final one in json['materials'] as List) FieldRule(one as Json)];
  List<FieldRule> get issues => [for (final one in json['issues'] as List) FieldRule(one as Json)];
  List<FieldRule> get safety => [for (final one in json['safety'] as List) FieldRule(one as Json)];
  List<FieldRule> get visitors => [for (final one in json['visitors'] as List) FieldRule(one as Json)];
  List<FieldRule> get nextDay => [for (final one in json['next_day'] as List) FieldRule(one as Json)];
}

extension type const AppConfigUpload(Json json) {
  int get partBytes => (json['part_bytes'] as num).toInt();
  int get voiceBytes => (json['voice_bytes'] as num).toInt();
  int get photoBytes => (json['photo_bytes'] as num).toInt();
  int get voiceSeconds => (json['voice_seconds'] as num).toInt();
  int get voiceNotesPerLog => (json['voice_notes_per_log'] as num).toInt();
}

extension type const AppConfig(Json json) {
  String get timeZone => json['time_zone'] as String;
  List<String> get languages => [for (final one in json['languages'] as List) one as String];
  AppConfigSections get sections => AppConfigSections(json['sections'] as Json);
  List<String> get units => [for (final one in json['units'] as List) one as String];
  List<String> get shifts => [for (final one in json['shifts'] as List) one as String];
  List<String> get weather => [for (final one in json['weather'] as List) one as String];
  List<String> get noWorkReasons => [for (final one in json['no_work_reasons'] as List) one as String];
  List<String> get photoCategories => [for (final one in json['photo_categories'] as List) one as String];
  AppConfigUpload get upload => AppConfigUpload(json['upload'] as Json);
  String get supportEmail => json['support_email'] as String;
  String get site => json['site'] as String;
}

extension type const FieldRule(Json json) {
  String get name => json['name'] as String;
  String get type => json['type'] as String;
  bool get required => json['required'] as bool;
  int? get max => (json['max'] as num?)?.toInt();
  List<String>? get options =>
      json['options'] == null ? null : [for (final one in json['options'] as List) one as String];
}

extension type const AppReleaseNewest(Json json) {
  String get version => json['version'] as String;
  int get build => (json['build'] as num).toInt();
  String get url => json['url'] as String;
  String? get notesBn => json['notes_bn'] as String?;
  String? get notesEn => json['notes_en'] as String?;
  String? get sha256 => json['sha256'] as String?;
}

extension type const AppRelease(Json json) {
  AppReleaseNewest? get newest => json['newest'] == null ? null : AppReleaseNewest(json['newest'] as Json);
  String get update => json['update'] as String;
}

extension type const Changes(Json json) {
  List<Json> get changes => [for (final one in json['changes'] as List) one as Json];
  String get cursor => json['cursor'] as String;
  bool get hasMore => json['has_more'] as bool;
}

extension type const Notifications(Json json) {
  List<Notification> get items => [for (final one in json['items'] as List) Notification(one as Json)];
  String? get nextCursor => json['next_cursor'] as String?;
}

extension type const Devices(Json json) {
  List<Device> get devices => [for (final one in json['devices'] as List) Device(one as Json)];
}

extension type const Exports(Json json) {
  List<Export> get exports => [for (final one in json['exports'] as List) Export(one as Json)];
}

extension type const Projects(Json json) {
  List<Project> get items => [for (final one in json['items'] as List) Project(one as Json)];
  String? get nextCursor => json['next_cursor'] as String?;
}

extension type const CarryForward(Json json) {
  String get logId => json['log_id'] as String;
  String get date => json['date'] as String;
  List<ManpowerItem> get manpower => [for (final one in json['manpower'] as List) ManpowerItem(one as Json)];
  List<EquipmentItem> get equipment => [for (final one in json['equipment'] as List) EquipmentItem(one as Json)];
  List<IssueItem> get issues => [for (final one in json['issues'] as List) IssueItem(one as Json)];
  List<NextDayItem> get nextDay => [for (final one in json['next_day'] as List) NextDayItem(one as Json)];
}

extension type const Logs(Json json) {
  List<LogLine> get items => [for (final one in json['items'] as List) LogLine(one as Json)];
  String? get nextCursor => json['next_cursor'] as String?;
}

extension type const WhatsappSummary(Json json) {
  String get text => json['text'] as String;
}

extension type const LogReports(Json json) {
  List<Report> get reports => [for (final one in json['reports'] as List) Report(one as Json)];
}

extension type const ShareLinks(Json json) {
  List<ShareLink> get shareLinks => [for (final one in json['share_links'] as List) ShareLink(one as Json)];
}

extension type const Kinds(Json json) {
  List<Kind> get kinds => [for (final one in json['kinds'] as List) Kind(one as Json)];
}

extension type const Records(Json json) {
  List<RecordLine> get items => [for (final one in json['items'] as List) RecordLine(one as Json)];
  String? get nextCursor => json['next_cursor'] as String?;
}

extension type const ChoicesItemsItem(Json json) {
  String get id => json['id'] as String;
  String get kind => json['kind'] as String;
  String get title => json['title'] as String;
  String get number => json['number'] as String;
  String? get unit => json['unit'] as String?;
  num? get rate => json['rate'] as num?;
  String? get type => json['type'] as String?;
  String get status => json['status'] as String;
}

extension type const Choices(Json json) {
  List<ChoicesItemsItem> get items => [for (final one in json['items'] as List) ChoicesItemsItem(one as Json)];
}

extension type const Prefill(Json json) {
  Json get data => json['data'] as Json;
  Json get lines => json['lines'] as Json;
  Json get refs => json['refs'] as Json;
}

extension type const RecordHistory(Json json) {
  List<RecordEvent> get events => [for (final one in json['events'] as List) RecordEvent(one as Json)];
}

extension type const FiguresFiguresItem(Json json) {
  String get name => json['name'] as String;
  String get title => json['title'] as String;
  String get about => json['about'] as String;
  String get group => json['group'] as String;
  String get plan => json['plan'] as String;
  bool get open => json['open'] as bool;
  List<String> get subjects => [for (final one in json['subjects'] as List) one as String];
}

extension type const Figures(Json json) {
  List<FiguresFiguresItem> get figures => [for (final one in json['figures'] as List) FiguresFiguresItem(one as Json)];
}

extension type const TemplatesProjectsItem(Json json) {
  String get value => json['value'] as String;
  String get label => json['label'] as String;
}

extension type const TemplatesChecklistsItem(Json json) {
  String get value => json['value'] as String;
  String get label => json['label'] as String;
}

extension type const Templates(Json json) {
  List<TemplatesProjectsItem> get projects => [
    for (final one in json['projects'] as List) TemplatesProjectsItem(one as Json),
  ];
  List<TemplatesChecklistsItem> get checklists => [
    for (final one in json['checklists'] as List) TemplatesChecklistsItem(one as Json),
  ];
}

extension type const ApplyTemplate(Json json) {
  int get made => (json['made'] as num).toInt();
}

extension type const ReadBoq(Json json) {
  List<List<Object?>> get rows => [
    for (final one in json['rows'] as List) [for (final one in one as List) one],
  ];
  Json get columns => json['columns'] as Json;
  int? get head => (json['head'] as num?)?.toInt();
}

extension type const ImportBoq(Json json) {
  int get made => (json['made'] as num).toInt();
}

extension type const ReadPaperSeenItemsItem(Json json) {
  String get name => json['name'] as String;
  num? get qty => json['qty'] as num?;
  String? get unit => json['unit'] as String?;
  bool get known => json['known'] as bool;
}

extension type const ReadPaperSeen(Json json) {
  String? get supplier => json['supplier'] as String?;
  String? get number => json['number'] as String?;
  List<ReadPaperSeenItemsItem> get items => [
    for (final one in json['items'] as List) ReadPaperSeenItemsItem(one as Json),
  ];
}

extension type const ReadPaper(Json json) {
  Json get data => json['data'] as Json;
  Json get lines => json['lines'] as Json;
  Json get refs => json['refs'] as Json;
  List<String> get check => [for (final one in json['check'] as List) one as String];
  ReadPaperSeen get seen => ReadPaperSeen(json['seen'] as Json);
}

extension type const Timeline(Json json) {
  List<Json> get items => [for (final one in json['items'] as List) one as Json];
  String? get nextCursor => json['next_cursor'] as String?;
}

extension type const PhotoMarks(Json json) {
  List<Json> get shapes => [for (final one in json['shapes'] as List) one as Json];
}

extension type const WeatherDaysItem(Json json) {
  String get date => json['date'] as String;
  String? get condition => json['condition'] as String?;
  num? get rain => json['rain'] as num?;
  int get wetHours => (json['wet_hours'] as num).toInt();
  num? get high => json['high'] as num?;
  num? get low => json['low'] as num?;
  num? get wind => json['wind'] as num?;
}

extension type const Weather(Json json) {
  bool get place => json['place'] as bool;
  String get source => json['source'] as String;
  List<WeatherDaysItem> get days => [for (final one in json['days'] as List) WeatherDaysItem(one as Json)];
}
