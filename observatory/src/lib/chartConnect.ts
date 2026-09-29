import * as echarts from 'echarts';
import type { ECharts } from 'echarts';

const connected = new Set<string>();

export function registerChartGroup(instance: ECharts, groupId: string) {
  if (!groupId) return;
  instance.group = groupId;
  if (!connected.has(groupId)) {
    echarts.connect(groupId);
    connected.add(groupId);
  }
}
