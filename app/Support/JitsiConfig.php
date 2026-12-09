<?php

namespace App\Support;

use App\Models\User;
use App\Models\VideoCallSetting;
use App\Models\VskCall;

/**
 * 09-12-2026 (user request "low bandwidth not working properly, waiting time high; default low bandwidth"): the URL
 * fragment of a Jitsi link. Jitsi reads "#config.x=JSON&interfaceConfig.y=JSON" in the browser; a fragment never reaches
 * a server log. Always: the person's name and type, no name screen, no "open in the app" page on phones (those two
 * screens were most of the wait). With low bandwidth on (the default): video capped at the set height, one remote
 * video, peer-to-peer for two people, VP9, no third-party requests (avatars, analytics) and, if set, camera off at start.
 */
class JitsiConfig
{
    /** @return array<string, mixed> key => value (JSON-encoded in the link) */
    public static function params(?User $viewer, ?VideoCallSetting $s = null): array
    {
        $s ??= VideoCallSetting::current();
        $p = [];
        if ($viewer) {
            $p['userInfo.displayName'] = $viewer->name.' ('.VskCall::roleOf($viewer).')';
        }
        $p += [
            'config.prejoinConfig.enabled' => false,
            'config.prejoinPageEnabled' => false,     // older Jitsi versions
            'config.disableDeepLinking' => true,      // phones: no "download the app" page
            'config.requireDisplayName' => false,
            'config.disableThirdPartyRequests' => true,
            'config.analytics.disabled' => true,
            'config.enableWelcomePage' => false,
            'interfaceConfig.SHOW_CHROME_EXTENSION_BANNER' => false,
            'interfaceConfig.DISABLE_JOIN_LEAVE_NOTIFICATIONS' => true,
        ];
        if ($s->low_bandwidth) {
            $h = (int) $s->max_height ?: 240;
            $p += [
                'config.resolution' => $h,
                'config.constraints.video.height.ideal' => $h,
                'config.constraints.video.height.max' => $h,
                'config.constraints.video.height.min' => 90,
                'config.constraints.video.frameRate.max' => 15,
                'config.p2p.enabled' => true,
                'config.channelLastN' => 1,
                'config.enableLayerSuspension' => true,
                'config.videoQuality.preferredCodec' => 'VP9',
                'config.disableAudioLevels' => true,
                'config.enableNoAudioDetection' => false,
                'config.enableNoisyMicDetection' => false,
                'config.disableSimulcast' => false,
                'config.startWithVideoMuted' => (bool) $s->start_audio_only,
            ];
        }

        return $p;
    }

    public static function fragment(?User $viewer, ?VideoCallSetting $s = null): string
    {
        return '#'.collect(self::params($viewer, $s))
            ->map(fn ($v, $k) => $k.'='.rawurlencode(json_encode($v, JSON_UNESCAPED_UNICODE)))
            ->implode('&');
    }
}
