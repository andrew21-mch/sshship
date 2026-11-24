import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { fetchAlertDelivery, updateAlertDelivery } from '../api/client';
import type { AlertSeverity, FirebaseWebConfig } from '../api/types';
import { ApiError } from '../api/errors';
import { disableBrowserPush, enableBrowserPush, isBrowserPushSupported } from '../lib/pushNotifications';

function toDatetimeLocal(iso: string | null): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function fromDatetimeLocal(value: string): string | null {
  if (!value.trim()) return null;
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return null;
  return d.toISOString();
}

export function AlertDeliveryPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['alert-delivery'], queryFn: fetchAlertDelivery });

  const [alertEmail, setAlertEmail] = useState('');
  const [digestMinutes, setDigestMinutes] = useState(30);
  const [cooldownMinutes, setCooldownMinutes] = useState(360);
  const [channelEmail, setChannelEmail] = useState(true);
  const [channelSlack, setChannelSlack] = useState(false);
  const [channelDiscord, setChannelDiscord] = useState(false);
  const [channelPagerduty, setChannelPagerduty] = useState(false);
  const [channelOpsgenie, setChannelOpsgenie] = useState(false);
  const [channelWebhook, setChannelWebhook] = useState(false);
  const [channelSms, setChannelSms] = useState(false);
  const [channelWhatsapp, setChannelWhatsapp] = useState(false);
  const [channelTelegram, setChannelTelegram] = useState(false);
  const [telegramConnected, setTelegramConnected] = useState(false);
  const [telegramConfigured, setTelegramConfigured] = useState(false);
  const [telegramConnectUrl, setTelegramConnectUrl] = useState('');
  const [whatsappConfigured, setWhatsappConfigured] = useState(false);
  const [channelPush, setChannelPush] = useState(false);
  const [slackWebhook, setSlackWebhook] = useState('');
  const [discordWebhook, setDiscordWebhook] = useState('');
  const [pagerdutyKey, setPagerdutyKey] = useState('');
  const [opsgenieKey, setOpsgenieKey] = useState('');
  const [opsgenieResponders, setOpsgenieResponders] = useState('');
  const [outboundWebhook, setOutboundWebhook] = useState('');
  const [smsPhone, setSmsPhone] = useState('');
  const [minSeverity, setMinSeverity] = useState<AlertSeverity>('critical');
  const [muteUntil, setMuteUntil] = useState('');
  const [clearMute, setClearMute] = useState(false);
  const [smsConfigured, setSmsConfigured] = useState(false);
  const [firebaseConfigured, setFirebaseConfigured] = useState(false);
  const [firebaseWeb, setFirebaseWeb] = useState<FirebaseWebConfig | null>(null);
  const [pushDeviceCount, setPushDeviceCount] = useState(0);
  const [pushBusy, setPushBusy] = useState(false);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const d = query.data?.delivery;
    if (!d) return;
    setAlertEmail(d.alert_email ?? '');
    setDigestMinutes(d.infra_email_digest_minutes);
    setCooldownMinutes(d.unreachable_alert_cooldown_minutes);
    setChannelEmail(d.alert_channel_email);
    setChannelSlack(d.alert_channel_slack);
    setChannelDiscord(d.alert_channel_discord);
    setChannelPagerduty(d.alert_channel_pagerduty);
    setChannelOpsgenie(d.alert_channel_opsgenie);
    setChannelWebhook(d.alert_channel_webhook);
    setChannelSms(d.alert_channel_sms);
    setChannelWhatsapp(d.alert_channel_whatsapp);
    setChannelTelegram(d.alert_channel_telegram);
    setTelegramConnected(d.telegram_connected);
    setTelegramConfigured(d.telegram_configured);
    setTelegramConnectUrl(d.telegram_connect_url);
    setWhatsappConfigured(d.whatsapp_configured);
    setChannelPush(d.alert_channel_push);
    setSlackWebhook(d.alert_slack_webhook ?? '');
    setDiscordWebhook(d.alert_discord_webhook ?? '');
    setPagerdutyKey(d.alert_pagerduty_routing_key ?? '');
    setOpsgenieKey(d.alert_opsgenie_api_key ?? '');
    setOpsgenieResponders(d.alert_opsgenie_responders ?? '');
    setOutboundWebhook(d.alert_outbound_webhook ?? '');
    setSmsPhone(d.alert_sms_phone ?? '');
    setMinSeverity(d.alert_critical_min_severity || 'critical');
    setMuteUntil(toDatetimeLocal(d.alert_mute_until));
    setClearMute(false);
    setSmsConfigured(d.sms_configured);
    setFirebaseConfigured(Boolean(d.firebase_configured));
    setFirebaseWeb(d.firebase_web);
    setPushDeviceCount(d.push_device_count ?? 0);
  }, [query.data]);

  const mutation = useMutation({
    mutationFn: updateAlertDelivery,
    onSuccess: async (res) => {
      setStatus(res.status ?? 'Saved.');
      setError(null);
      await queryClient.invalidateQueries({ queryKey: ['alert-delivery'] });
    },
    onError: (err) => {
      setStatus(null);
      setError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    mutation.mutate({
      alert_email: alertEmail.trim() || null,
      infra_email_digest_minutes: digestMinutes,
      unreachable_alert_cooldown_minutes: cooldownMinutes,
      alert_channel_email: channelEmail,
      alert_channel_slack: channelSlack,
      alert_channel_discord: channelDiscord,
      alert_channel_pagerduty: channelPagerduty,
      alert_channel_opsgenie: channelOpsgenie,
      alert_channel_webhook: channelWebhook,
      alert_channel_sms: channelSms,
      alert_channel_whatsapp: channelWhatsapp,
      alert_channel_telegram: channelTelegram,
      alert_channel_push: channelPush,
      alert_slack_webhook: slackWebhook.trim() || null,
      alert_discord_webhook: discordWebhook.trim() || null,
      alert_pagerduty_routing_key: pagerdutyKey.trim() || null,
      alert_opsgenie_api_key: opsgenieKey.trim() || null,
      alert_opsgenie_responders: opsgenieResponders.trim() || null,
      alert_outbound_webhook: outboundWebhook.trim() || null,
      alert_sms_phone: smsPhone.trim() || null,
      alert_critical_min_severity: minSeverity,
      clear_mute: clearMute,
      alert_mute_until: clearMute ? null : fromDatetimeLocal(muteUntil),
    });
  };

  const onEnablePush = async () => {
    if (!firebaseWeb) return;
    setPushBusy(true);
    setError(null);
    try {
      await enableBrowserPush(firebaseWeb);
      setChannelPush(true);
      await updateAlertDelivery({ alert_channel_push: true });
      setStatus('Browser push enabled for this device.');
      await queryClient.invalidateQueries({ queryKey: ['alert-delivery'] });
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to enable push.');
    } finally {
      setPushBusy(false);
    }
  };

  const onDisablePush = async () => {
    setPushBusy(true);
    setError(null);
    try {
      await disableBrowserPush();
      setChannelPush(false);
      await updateAlertDelivery({ alert_channel_push: false });
      setStatus('Browser push disabled.');
      await queryClient.invalidateQueries({ queryKey: ['alert-delivery'] });
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to disable push.');
    } finally {
      setPushBusy(false);
    }
  };

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading alert delivery…</p>;
  }

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Alert delivery</h1>
          <p className="mt-1 text-sm text-slate-500">Email, chat, and paging destinations for infra alerts</p>
        </div>
        <div className="flex flex-wrap gap-3">
          <Link to="/settings/mutes" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            Mute windows
          </Link>
          <Link to="/account" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            ← Account
          </Link>
        </div>
      </div>

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{error}</div>
      ) : null}
      {status ? (
        <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
          {status}
        </div>
      ) : null}

      {query.error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(query.error as Error).message}
        </div>
      ) : null}

      <form onSubmit={onSubmit} className="panel space-y-4">
        <div>
          <label className="field-label" htmlFor="alert-email">
            Alert email (optional override)
          </label>
          <input
            id="alert-email"
            className="field"
            type="email"
            value={alertEmail}
            onChange={(e) => setAlertEmail(e.target.value)}
            placeholder="ops@example.com"
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="field-label" htmlFor="digest">
              Email digest (minutes)
            </label>
            <input
              id="digest"
              className="field"
              type="number"
              min={5}
              max={1440}
              value={digestMinutes}
              onChange={(e) => setDigestMinutes(Number(e.target.value))}
            />
          </div>
          <div>
            <label className="field-label" htmlFor="cooldown">
              Unreachable cooldown (minutes)
            </label>
            <input
              id="cooldown"
              className="field"
              type="number"
              min={60}
              max={10080}
              value={cooldownMinutes}
              onChange={(e) => setCooldownMinutes(Number(e.target.value))}
            />
          </div>
        </div>

        <div>
          <label className="field-label" htmlFor="min-severity">
            Minimum severity for critical outbound
          </label>
          <select
            id="min-severity"
            className="field"
            value={minSeverity}
            onChange={(e) => setMinSeverity(e.target.value as AlertSeverity)}
          >
            <option value="info">Info</option>
            <option value="warning">Warning</option>
            <option value="critical">Critical</option>
          </select>
        </div>

        <fieldset className="m-0 space-y-2 border-0 p-0">
          <legend className="field-label mb-1">Channels</legend>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelEmail} onChange={(e) => setChannelEmail(e.target.checked)} />
            Email
          </label>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelSlack} onChange={(e) => setChannelSlack(e.target.checked)} />
            Slack
          </label>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelDiscord} onChange={(e) => setChannelDiscord(e.target.checked)} />
            Discord
          </label>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelPagerduty} onChange={(e) => setChannelPagerduty(e.target.checked)} />
            PagerDuty
          </label>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelOpsgenie} onChange={(e) => setChannelOpsgenie(e.target.checked)} />
            Opsgenie
          </label>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelWebhook} onChange={(e) => setChannelWebhook(e.target.checked)} />
            Outbound webhook
          </label>
          <label className="flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={channelSms} onChange={(e) => setChannelSms(e.target.checked)} />
            SMS{!smsConfigured ? ' (not configured)' : ''}
          </label>
          <label className={`flex items-center gap-2 text-sm ${whatsappConfigured ? 'text-slate-300' : 'text-slate-500'}`}>
            <input
              type="checkbox"
              checked={channelWhatsapp}
              disabled={!whatsappConfigured}
              onChange={(e) => setChannelWhatsapp(e.target.checked)}
            />
            WhatsApp{!whatsappConfigured ? ' (not configured)' : ''}
          </label>
          <label className={`flex items-center gap-2 text-sm ${telegramConnected ? 'text-slate-300' : 'text-slate-500'}`}>
            <input
              type="checkbox"
              checked={channelTelegram}
              disabled={!telegramConnected}
              onChange={(e) => setChannelTelegram(e.target.checked)}
            />
            Telegram
            {telegramConfigured && !telegramConnected ? (
              <a href={telegramConnectUrl} target="_blank" rel="noreferrer" className="text-sky-400 hover:underline">
                (connect)
              </a>
            ) : null}
            {!telegramConfigured ? ' (not configured)' : ''}
          </label>
          <label className={`flex items-center gap-2 text-sm ${firebaseConfigured ? 'text-slate-300' : 'text-slate-500'}`}>
            <input
              type="checkbox"
              checked={channelPush}
              disabled={!firebaseConfigured}
              onChange={(e) => setChannelPush(e.target.checked)}
            />
            Browser push{!firebaseConfigured ? ' (Firebase not configured)' : ''}
          </label>
        </fieldset>

        <div className="rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3 space-y-2">
          <p className="m-0 text-sm font-medium text-slate-200">Firebase push</p>
          {!firebaseConfigured ? (
            <p className="m-0 text-xs text-slate-500">
              Optional. Leave Firebase unset and everything else keeps working. To enable later, set
              FIREBASE_* env vars on the control plane and reload.
            </p>
          ) : (
            <>
              <p className="m-0 text-xs text-slate-500">
                {pushDeviceCount} registered device{pushDeviceCount === 1 ? '' : 's'} on this account.
                {!isBrowserPushSupported() ? ' This browser cannot register for web push.' : null}
              </p>
              <div className="flex flex-wrap gap-2">
                <button
                  type="button"
                  className="btn-secondary text-xs"
                  disabled={pushBusy || !isBrowserPushSupported()}
                  onClick={() => void onEnablePush()}
                >
                  {pushBusy ? 'Working…' : 'Enable on this browser'}
                </button>
                <button
                  type="button"
                  className="btn-secondary text-xs"
                  disabled={pushBusy}
                  onClick={() => void onDisablePush()}
                >
                  Disable this browser
                </button>
              </div>
            </>
          )}
        </div>

        <div>
          <label className="field-label" htmlFor="slack-hook">
            Slack webhook URL
          </label>
          <input
            id="slack-hook"
            className="field"
            type="url"
            value={slackWebhook}
            onChange={(e) => setSlackWebhook(e.target.value)}
            placeholder="https://hooks.slack.com/…"
          />
        </div>

        <div>
          <label className="field-label" htmlFor="discord-hook">
            Discord webhook URL
          </label>
          <input
            id="discord-hook"
            className="field"
            type="url"
            value={discordWebhook}
            onChange={(e) => setDiscordWebhook(e.target.value)}
            placeholder="https://discord.com/api/webhooks/…"
          />
        </div>

        <div>
          <label className="field-label" htmlFor="pd-key">
            PagerDuty routing key
          </label>
          <input
            id="pd-key"
            className="field"
            type="password"
            autoComplete="off"
            value={pagerdutyKey}
            onChange={(e) => setPagerdutyKey(e.target.value)}
            placeholder="Events API v2 routing key"
          />
        </div>

        <div>
          <label className="field-label" htmlFor="og-key">
            Opsgenie API key
          </label>
          <input
            id="og-key"
            className="field"
            type="password"
            autoComplete="off"
            value={opsgenieKey}
            onChange={(e) => setOpsgenieKey(e.target.value)}
          />
        </div>

        <div>
          <label className="field-label" htmlFor="og-responders">
            Opsgenie responders (optional)
          </label>
          <input
            id="og-responders"
            className="field"
            value={opsgenieResponders}
            onChange={(e) => setOpsgenieResponders(e.target.value)}
            placeholder="team:ops,user:alice@example.com"
          />
        </div>

        <div>
          <label className="field-label" htmlFor="outbound-hook">
            Outbound webhook URL
          </label>
          <input
            id="outbound-hook"
            className="field"
            type="url"
            value={outboundWebhook}
            onChange={(e) => setOutboundWebhook(e.target.value)}
            placeholder="https://…"
          />
        </div>

        <div>
          <label className="field-label" htmlFor="sms-phone">
            Mobile number for SMS / WhatsApp (E.164)
          </label>
          <input
            id="sms-phone"
            className="field"
            value={smsPhone}
            onChange={(e) => setSmsPhone(e.target.value)}
            placeholder="+237680000000"
          />
        </div>

        <div>
          <label className="field-label" htmlFor="mute-until">
            Personal mute until
          </label>
          <input
            id="mute-until"
            className="field"
            type="datetime-local"
            value={muteUntil}
            onChange={(e) => {
              setMuteUntil(e.target.value);
              setClearMute(false);
            }}
            disabled={clearMute}
          />
          <label className="mt-2 flex items-center gap-2 text-sm text-slate-300">
            <input type="checkbox" checked={clearMute} onChange={(e) => setClearMute(e.target.checked)} />
            Clear personal mute
          </label>
          <p className="m-0 mt-2 text-xs text-slate-500">
            For scoped mute windows, use{' '}
            <Link to="/settings/mutes" className="text-sky-400 no-underline hover:text-sky-300">
              Alert mutes
            </Link>
            .
          </p>
        </div>

        <button type="submit" className="btn-primary" disabled={mutation.isPending}>
          {mutation.isPending ? 'Saving…' : 'Save delivery settings'}
        </button>
      </form>
    </div>
  );
}
