<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppLog;
use App\Core\DeviceGate;
use App\Core\Paths;
use App\Core\Settings;

/**
 * «Доступ с телефона» (этап 7.14): выключатель и обмен с лаунчером Windows через папку net (Paths::net()).
 *
 *   lan.json    — пишет программа: {"version":1,"enabled":true,"updated_at":"…"}. Лаунчер по нему решает, слушать
 *                 0.0.0.0 или только 127.0.0.1. Файла нет или он не читается — доступ выключен.
 *   status.json — пишет лаунчер, программа только показывает:
 *                 {"version":1,"listening":true,"port":8000,
 *                  "addresses":[{"ip":"192.168.1.50","name":"Wi-Fi","network":"private"}],
 *                  "firewall":"ok","error":"","updated_at":"…"}
 *                 network: private | public | unknown; firewall: ok | missing | unknown.
 *
 * Файлы решают только, слышит ли программа сеть. Кого пускать, решает App\Core\DeviceGate по базе: даже если сервер
 * слушает 0.0.0.0, без lan_enabled = 1 по сети ответ 403.
 */
final class LanAccess
{
    public const SETTING = 'lan_enabled';
    public const VERSION = 1;

    public static function enabled(): bool
    {
        return Settings::get(self::SETTING) === '1';
    }

    /** Включить или выключить. Выключено — строки в настройках нет (как и было до первого включения). */
    public static function set(bool $on): void
    {
        Settings::set(self::SETTING, $on ? '1' : null);
        self::sync();
    }

    /** Записать lan.json по настройке. Сбой записи настройку не отменяет — уходит в журнал. */
    public static function sync(): bool
    {
        $dir = Paths::net();
        $json = (string) json_encode(['version' => self::VERSION, 'enabled' => self::enabled(), 'updated_at' => date('c')], JSON_PRETTY_PRINT);
        $tmp = $dir . '/lan.json.tmp';
        if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
            || @file_put_contents($tmp, $json) === false || !@rename($tmp, $dir . '/lan.json')) {
            AppLog::write('LanAccess: cannot write ' . $dir . '/lan.json');
            return false;
        }
        return true;
    }

    /**
     * Что сообщил лаунчер; null — лаунчера нет (Docker, свой сервер) или файл непонятный.
     * @return array{listening:bool,port:int,addresses:list<array{ip:string,name:string,network:string}>,firewall:string,error:string}|null
     */
    public static function status(): ?array
    {
        $raw = @file_get_contents(Paths::net() . '/status.json');
        if ($raw === false) {
            return null;
        }
        $data = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $raw), true);
        if (!is_array($data) || ($data['version'] ?? null) !== self::VERSION) {
            return null;
        }
        $port = is_int($data['port'] ?? null) && $data['port'] > 0 && $data['port'] < 65536 ? $data['port'] : 0;
        $addresses = [];
        foreach (is_array($data['addresses'] ?? null) ? $data['addresses'] : [] as $a) {
            if (is_array($a) && is_string($a['ip'] ?? null) && DeviceGate::isPrivateAddress($a['ip'])) {
                $addresses[] = [
                    'ip'      => $a['ip'],
                    'name'    => mb_substr(is_string($a['name'] ?? null) ? $a['name'] : '', 0, 60),
                    'network' => in_array($a['network'] ?? '', ['private', 'public'], true) ? $a['network'] : 'unknown',
                ];
            }
        }
        return [
            'listening' => ($data['listening'] ?? false) === true && $port > 0,
            'port'      => $port,
            'addresses' => $addresses,
            'firewall'  => in_array($data['firewall'] ?? '', ['ok', 'missing'], true) ? $data['firewall'] : 'unknown',
            'error'     => mb_substr(is_string($data['error'] ?? null) ? $data['error'] : '', 0, 300),
        ];
    }

    /**
     * Адреса для телефона. От лаунчера — если он есть; на своём сервере под Windows — адреса этого компьютера.
     * В Docker адрес контейнера телефону не поможет (порт и так проброшен только на 127.0.0.1) — список пуст.
     * @return list<array{url:string,label:string,name:string,network:string}>
     */
    public static function addresses(?array $status): array
    {
        if ($status !== null) {
            if (!$status['listening']) {
                return [];
            }
            $list = $status['addresses'];
            $port = $status['port'];
        } else {
            $list = [];
            $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
            if (PHP_OS_FAMILY === 'Windows') {
                foreach (@gethostbynamel((string) gethostname()) ?: [] as $ip) {
                    if (DeviceGate::isPrivateAddress($ip)) {
                        $list[] = ['ip' => $ip, 'name' => '', 'network' => 'unknown'];
                    }
                }
            }
        }
        return array_map(static function (array $a) use ($port): array {
            $label = $a['ip'] . ($port === 80 ? '' : ':' . $port);
            return ['url' => 'http://' . $label . '/', 'label' => $label, 'name' => $a['name'], 'network' => $a['network']];
        }, $list);
    }
}
