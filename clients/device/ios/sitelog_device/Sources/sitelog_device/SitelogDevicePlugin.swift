import Flutter
import UIKit

public class SitelogDevicePlugin: NSObject, FlutterPlugin, DeviceApi, UIDocumentPickerDelegate {
  private static let tag = Data("net.geckox.sitelog.device".utf8)
  private var saving: CheckedContinuation<Bool, Never>?

  public static func register(with registrar: FlutterPluginRegistrar) {
    DeviceApiSetup.setUp(binaryMessenger: registrar.messenger(), api: SitelogDevicePlugin())
  }

  func info() throws -> AppInfo {
    let bundle = Bundle.main.infoDictionary ?? [:]
    return AppInfo(
      platform: "ios",
      device: "\(UIDevice.current.model) (iOS \(UIDevice.current.systemVersion))",
      version: bundle["CFBundleShortVersionString"] as? String ?? "",
      build: Int64(bundle["CFBundleVersion"] as? String ?? "") ?? 0,
      fromStore: true
    )
  }

  // MARK: The key of this installation

  private struct KeyProblem: Error {}

  private func key() throws -> SecKey {
    let query: [CFString: Any] = [
      kSecClass: kSecClassKey,
      kSecAttrApplicationTag: Self.tag,
      kSecAttrKeyType: kSecAttrKeyTypeECSECPrimeRandom,
      kSecReturnRef: true,
    ]
    var found: CFTypeRef?
    if SecItemCopyMatching(query as CFDictionary, &found) == errSecSuccess {
      return found as! SecKey
    }
    // The simulator and very old phones have no Secure Enclave. There the key stays in the keychain.
    guard let made = make(inEnclave: true) ?? make(inEnclave: false) else {
      throw KeyProblem()
    }
    return made
  }

  private func make(inEnclave: Bool) -> SecKey? {
    guard
      let access = SecAccessControlCreateWithFlags(
        nil, kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly, inEnclave ? .privateKeyUsage : [], nil)
    else {
      return nil
    }
    var values: [CFString: Any] = [
      kSecAttrKeyType: kSecAttrKeyTypeECSECPrimeRandom,
      kSecAttrKeySizeInBits: 256,
      kSecPrivateKeyAttrs: [
        kSecAttrIsPermanent: true,
        kSecAttrApplicationTag: Self.tag,
        kSecAttrAccessControl: access,
      ] as [CFString: Any],
    ]
    if inEnclave {
      values[kSecAttrTokenID] = kSecAttrTokenIDSecureEnclave
    }
    return SecKeyCreateRandomKey(values as CFDictionary, nil)
  }

  func publicKey() throws -> FlutterStandardTypedData {
    guard
      let open = SecKeyCopyPublicKey(try key()),
      let point = SecKeyCopyExternalRepresentation(open, nil) as Data?, point.count == 65
    else {
      throw KeyProblem()
    }
    // The first byte only says that both numbers follow.
    return FlutterStandardTypedData(bytes: Data(point.dropFirst()))
  }

  func sign(message: FlutterStandardTypedData) throws -> FlutterStandardTypedData {
    guard
      let signature = SecKeyCreateSignature(
        try key(), .ecdsaSignatureMessageX962SHA256, message.data as CFData, nil) as Data?
    else {
      throw KeyProblem()
    }
    return FlutterStandardTypedData(bytes: signature)
  }

  func forgetKey() throws {
    SecItemDelete([kSecClass: kSecClassKey, kSecAttrApplicationTag: Self.tag] as CFDictionary)
  }

  // MARK: Recording. iOS shows by itself that the microphone is on.

  func startRecording(title: String, text: String) throws {}

  func stopRecording() throws {}

  // MARK: Files

  @MainActor
  func save(path: String, name: String, mime: String) async throws -> Bool {
    let scenes = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }
    guard var screen = scenes.flatMap(\.windows).first(where: \.isKeyWindow)?.rootViewController else { return false }
    while let above = screen.presentedViewController {
      screen = above
    }
    // The picker saves the file under the name that it has.
    let folder = FileManager.default.temporaryDirectory.appendingPathComponent(UUID().uuidString)
    try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
    defer { try? FileManager.default.removeItem(at: folder) }
    let copy = folder.appendingPathComponent(name)
    try FileManager.default.copyItem(at: URL(fileURLWithPath: path), to: copy)
    saving?.resume(returning: false)
    return await withCheckedContinuation { answer in
      saving = answer
      let picker = UIDocumentPickerViewController(forExporting: [copy], asCopy: true)
      picker.delegate = self
      screen.present(picker, animated: true)
    }
  }

  public func documentPicker(_ picker: UIDocumentPickerViewController, didPickDocumentsAt urls: [URL]) {
    saving?.resume(returning: !urls.isEmpty)
    saving = nil
  }

  public func documentPickerWasCancelled(_ picker: UIDocumentPickerViewController) {
    saving?.resume(returning: false)
    saving = nil
  }

  func openSettings() throws -> Bool {
    guard let address = URL(string: UIApplication.openSettingsURLString) else { return false }
    UIApplication.shared.open(address)
    return true
  }

  func keepOutOfBackup(path: String) throws {
    var url = URL(fileURLWithPath: path)
    var values = URLResourceValues()
    values.isExcludedFromBackup = true
    try url.setResourceValues(values)
  }
}
