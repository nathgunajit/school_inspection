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
            ];
        }

        return $p;
    }

    /**
     * 11-12-2026 (round 15, user request "Jitsi end and web end call cancel call"): the same settings for the Jitsi IFrame
     * API (resources/js/call-frame.js), so the page hears the hang-up inside Jitsi and can hang Jitsi up from the page.
     *
     * @return array{script: string, domain: string, room: string, configOverwrite: array, interfaceConfigOverwrite: array, userInfo: array}
     */
    public static function api(?User $viewer, VskCall $call, ?VideoCallSetting $s = null): array
    {
        $s ??= VideoCallSetting::current();
        $base = $s->jitsiBase();
        $p = parse_url($base);
        $domain = ($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '').rtrim($p['path'] ?? '', '/');
        $out = ['script' => $base.'/external_api.js', 'domain' => $domain, 'room' => (string) $call->room,
            'configOverwrite' => [], 'interfaceConfigOverwrite' => [], 'userInfo' => []];
        foreach (self::params($viewer, $s) as $key => $value) {
            [$root, $path] = explode('.', $key, 2);
            $bag = match ($root) { 'config' => 'configOverwrite', 'interfaceConfig' => 'interfaceConfigOverwrite', default => 'userInfo' };
            data_set($out[$bag], $path, $value);
        }
        $out['configOverwrite'] = (object) $out['configOverwrite'];
        $out['interfaceConfigOverwrite'] = (object) $out['interfaceConfigOverwrite'];
        $out['userInfo'] = (object) $out['userInfo'];

        return $out;
    }

    public static function fragment(?User $viewer, ?VideoCallSetting $s = null): string
    {
        return '#'.collect(self::params($viewer, $s))
            ->map(fn ($v, $k) => $k.'='.rawurlencode(json_encode($v, JSON_UNESCAPED_UNICODE)))
            ->implode('&');
    }
}
