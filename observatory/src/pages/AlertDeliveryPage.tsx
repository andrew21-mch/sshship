import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { fetchAlertDelivery, updateAlertDelivery } from '../api/client';
import { ApiError } from '../api/errors';

export function AlertDeliveryPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['alert-delivery'], queryFn: fetchAlertDelivery });

  const [alertEmail, setAlertEmail] = useState('');
  const [digestMinutes, setDigestMinutes] = useState(30);
  const [cooldownMinutes, setCooldownMinutes] = useState(360);
  const [channelEmail, setChannelEmail] = useState(true);
  const [channelSlack, setChannelSlack] = useState(false);
  const [channelDiscord, setChannelDiscord] = useState(false);
  const [slackWebhook, setSlackWebhook] = useState('');
  const [discordWebhook, setDiscordWebhook] = useState('');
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
    setSlackWebhook(d.alert_slack_webhook ?? '');
    setDiscordWebhook(d.alert_discord_webhook ?? '');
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
      alert_slack_webhook: slackWebhook.trim() || null,
      alert_discord_webhook: discordWebhook.trim() || null,
    });
  };

  if (query.isLoading) {
    return <p className="text-sm text-slate-400">Loading alert delivery…</p>;
  }

  return (
    <div className="page fade-in max-w-2xl space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Alert delivery</h1>
          <p className="mt-1 text-sm text-slate-500">Email, Slack, and Discord destinations for infra alerts</p>
        </div>
        <Link to="/account" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
          ← Account
        </Link>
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
        </fieldset>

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

        <button type="submit" className="btn-primary" disabled={mutation.isPending}>
          {mutation.isPending ? 'Saving…' : 'Save delivery settings'}
        </button>
      </form>
    </div>
  );
}
