/** Minimal SSE parser for fetch() streams (EventSource cannot set Bearer headers). */

export type SseHandler = {
  onEvent: (event: string, data: string) => void;
  onError?: (message: string) => void;
};

export async function consumeSse(
  res: Response,
  handler: SseHandler,
  signal?: AbortSignal,
): Promise<void> {
  if (!res.ok) {
    const text = await res.text().catch(() => '');
    throw new Error(text || `Stream failed (${res.status})`);
  }
  if (!res.body) {
    throw new Error('No stream body');
  }

  const reader = res.body.getReader();
  const decoder = new TextDecoder();
  let buffer = '';
  let event = 'message';
  let dataLines: string[] = [];

  const flush = () => {
    if (dataLines.length === 0) {
      event = 'message';
      return;
    }
    handler.onEvent(event, dataLines.join('\n'));
    event = 'message';
    dataLines = [];
  };

  try {
    while (true) {
      if (signal?.aborted) break;
      const { done, value } = await reader.read();
      if (done) break;
      buffer += decoder.decode(value, { stream: true });
      const parts = buffer.split(/\r?\n/);
      buffer = parts.pop() ?? '';
      for (const line of parts) {
        if (line === '') {
          flush();
          continue;
        }
        if (line.startsWith(':')) continue;
        if (line.startsWith('event:')) {
          event = line.slice(6).trim() || 'message';
          continue;
        }
        if (line.startsWith('data:')) {
          dataLines.push(line.slice(5).replace(/^ /, ''));
        }
      }
    }
    flush();
  } catch (e) {
    if (signal?.aborted) return;
    handler.onError?.((e as Error).message || 'Stream interrupted');
    throw e;
  } finally {
    try {
      reader.releaseLock();
    } catch {
      /* ignore */
    }
  }
}
