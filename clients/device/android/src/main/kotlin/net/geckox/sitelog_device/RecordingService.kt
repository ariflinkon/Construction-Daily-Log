package net.geckox.sitelog_device

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder

/**
 * Shows that the app records, which lets the recording go on with a locked screen or during another app.
 * The recording itself runs in the app.
 */
class RecordingService : Service() {
    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        val title = intent?.getStringExtra(TITLE).orEmpty()
        val builder =
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                getSystemService(NotificationManager::class.java)
                    .createNotificationChannel(NotificationChannel(CHANNEL, title, NotificationManager.IMPORTANCE_LOW))
                Notification.Builder(this, CHANNEL)
            } else {
                @Suppress("DEPRECATION")
                Notification.Builder(this)
            }
        val open = packageManager.getLaunchIntentForPackage(packageName)
        val notification =
            builder
                .setSmallIcon(R.drawable.sitelog_mic)
                .setContentTitle(title)
                .setContentText(intent?.getStringExtra(TEXT))
                .setOngoing(true)
                .setUsesChronometer(true)
                .setContentIntent(PendingIntent.getActivity(this, 0, open, PendingIntent.FLAG_IMMUTABLE))
                .build()
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            startForeground(ID, notification, ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE)
        } else {
            startForeground(ID, notification)
        }
        return START_NOT_STICKY
    }

    /** The person closed the app. What was recorded so far is kept. */
    override fun onTaskRemoved(rootIntent: Intent?) = stopSelf()

    companion object {
        const val TITLE = "title"
        const val TEXT = "text"
        private const val CHANNEL = "recording"
        private const val ID = 7
    }
}
