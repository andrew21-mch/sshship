import { Suspense, lazy, useEffect, type ComponentProps } from 'react';
import { ensureObservatoryTheme } from '../lib/echartsTheme';
import { ChartSkeleton } from './Skeleton';

const ReactECharts = lazy(() => import('echarts-for-react'));

type Props = ComponentProps<typeof ReactECharts>;

export function LazyECharts({ style, ...rest }: Props) {
  const h = typeof style?.height === 'number' ? style.height : 280;

  useEffect(() => {
    ensureObservatoryTheme();
  }, []);

  return (
    <Suspense fallback={<ChartSkeleton height={h} />}>
      <ReactECharts style={style} theme="observatory-dark" {...rest} />
    </Suspense>
  );
}
