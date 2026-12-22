package net.geckox.sitelog_device

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import io.flutter.embedding.engine.plugins.FlutterPlugin
import io.flutter.embedding.engine.plugins.activity.ActivityAware
import io.flutter.embedding.engine.plugins.activity.ActivityPluginBinding
import io.flutter.plugin.common.PluginRegistry
import java.io.File
import java.math.BigInteger
import java.security.KeyPairGenerator
import java.security.KeyStore
import java.security.PrivateKey
import java.security.Signature
import java.security.interfaces.ECPublicKey
import java.security.spec.ECGenParameterSpec
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

class SitelogDevicePlugin :
    FlutterPlugin,
    ActivityAware,
    PluginRegistry.ActivityResultListener,
    DeviceApi {
    private lateinit var context: Context
    private var activity: ActivityPluginBinding? = null
    private var saving: CompletableDeferred<Uri?>? = null

    override fun onAttachedToEngine(binding: FlutterPlugin.FlutterPluginBinding) {
        context = binding.applicationContext
        DeviceApi.setUp(binding.binaryMessenger, this)
    }

    override fun onDetachedFromEngine(binding: FlutterPlugin.FlutterPluginBinding) = DeviceApi.setUp(binding.binaryMessenger, null)

    override fun onAttachedToActivity(binding: ActivityPluginBinding) {
        activity = binding
        binding.addActivityResultListener(this)
    }

    override fun onDetachedFromActivity() {
        activity?.removeActivityResultListener(this)
        activity = null
    }

    override fun onReattachedToActivityForConfigChanges(binding: ActivityPluginBinding) = onAttachedToActivity(binding)

    override fun onDetachedFromActivityForConfigChanges() = onDetachedFromActivity()

    override fun info(): AppInfo {
        val packages = context.packageManager
        val app = packages.getPackageInfo(context.packageName, 0)
        val build =
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                app.longVersionCode
            } else {
                @Suppress("DEPRECATION")
                app.versionCode.toLong()
            }
        val from =
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                packages.getInstallSourceInfo(context.packageName).installingPackageName
            } else {
                @Suppress("DEPRECATION")
                packages.getInstallerPackageName(context.packageName)
            }
        val maker = Build.MANUFACTURER.replaceFirstChar(Char::uppercase)
        val device = if (Build.MODEL.startsWith(maker, ignoreCase = true)) Build.MODEL else "$maker ${Build.MODEL}"
        return AppInfo("android", device, app.versionName.orEmpty(), build, from == "com.android.vending")
    }

    // ---- the key of this installation

    private val store by lazy { KeyStore.getInstance(STORE).apply { load(null) } }

    override fun publicKey(): ByteArray {
        if (!store.containsAlias(KEY)) {
            KeyPairGenerator.getInstance(KeyProperties.KEY_ALGORITHM_EC, STORE).run {
                initialize(
                    KeyGenParameterSpec
                        .Builder(KEY, KeyProperties.PURPOSE_SIGN)
                        .setAlgorithmParameterSpec(ECGenParameterSpec("secp256r1"))
                        .setDigests(KeyProperties.DIGEST_SHA256)
                        .build(),
                )
                generateKeyPair()
            }
        }
        val point = (store.getCertificate(KEY).publicKey as ECPublicKey).w
        return point.affineX.bytes() + point.affineY.bytes()
    }

    private fun BigInteger.bytes(): ByteArray = toByteArray().let { ByteArray(32 - minOf(32, it.size)) + it.takeLast(32) }

    override fun sign(message: ByteArray): ByteArray =
        Signature.getInstance("SHA256withECDSA").run {
            initSign(store.getKey(KEY, null) as PrivateKey)
            update(message)
            sign()
        }

    override fun forgetKey() = store.deleteEntry(KEY)

    // ---- recording

    override fun startRecording(
        title: String,
        text: String,
    ) {
        val intent =
            Intent(context, RecordingService::class.java)
                .putExtra(RecordingService.TITLE, title)
                .putExtra(RecordingService.TEXT, text)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            context.startForegroundService(intent)
        } else {
            context.startService(intent)
        }
    }

    override fun stopRecording() {
        context.stopService(Intent(context, RecordingService::class.java))
    }

    // ---- files

    override suspend fun save(
        path: String,
        name: String,
        mime: String,
    ): Boolean {
        val screen = activity?.activity ?: return false
        saving?.complete(null)
        val asked = CompletableDeferred<Uri?>()
        saving = asked
        screen.startActivityForResult(
            Intent(Intent.ACTION_CREATE_DOCUMENT)
                .addCategory(Intent.CATEGORY_OPENABLE)
                .setType(mime)
                .putExtra(Intent.EXTRA_TITLE, name),
            SAVE,
        )
        val place = asked.await() ?: return false
        withContext(Dispatchers.IO) {
            context.contentResolver.openOutputStream(place, "wt")!!.use { out -> File(path).inputStream().use { it.copyTo(out) } }
        }
        return true
    }

    override fun onActivityResult(
        code: Int,
        result: Int,
        data: Intent?,
    ): Boolean {
        if (code != SAVE) return false
        saving?.complete(data?.data?.takeIf { result == Activity.RESULT_OK })
        saving = null
        return true
    }

    override fun openSettings(): Boolean {
        val screen = activity?.activity ?: return false
        screen.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", context.packageName, null)))
        return true
    }

    /** The manifest already keeps everything of this app out of backups. */
    override fun keepOutOfBackup(path: String) = Unit

    private companion object {
        const val STORE = "AndroidKeyStore"
        const val KEY = "sitelog.device"
        const val SAVE = 7301
    }
}
