interface ChartSkeletonProps {
  height?: number;
}

export function ChartSkeleton({ height = 280 }: ChartSkeletonProps) {
  return (
    <div className="space-y-3" style={{ height }} aria-hidden>
      <div className="flex gap-2">
        <div className="h-3 w-12 rounded shimmer" />
        <div className="h-3 w-12 rounded shimmer" />
        <div className="h-3 w-12 rounded shimmer" />
      </div>
      <div className="relative flex-1 rounded-lg shimmer" style={{ height: height - 24 }}>
        <div className="absolute inset-x-4 bottom-6 top-4 border-l border-b border-[#2a2d33]/80" />
        <svg className="absolute inset-x-6 bottom-8 top-6 w-[calc(100%-3rem)] opacity-30" preserveAspectRatio="none">
          <path
            d="M0,80 Q40,60 80,70 T160,50 T240,65 T320,40 T400,55"
            fill="none"
            stroke="rgb(71 85 105)"
            strokeWidth="2"
            vectorEffect="non-scaling-stroke"
          />
        </svg>
      </div>
    </div>
  );
}

export function CardSkeleton() {
  return (
    <div className="dashboard-panel rounded-lg border border-[#2a2d33] bg-[#111214]/90 p-4" aria-hidden>
      <div className="flex justify-between gap-2">
        <div className="space-y-2">
          <div className="h-4 w-32 rounded shimmer" />
          <div className="h-3 w-24 rounded shimmer" />
        </div>
        <div className="h-3 w-14 rounded shimmer" />
      </div>
      <div className="mt-4">
        <div className="h-10 w-full rounded shimmer" />
      </div>
      <div className="mt-3 border-t border-[#2a2d33]/60 pt-3">
        <div className="h-14 rounded shimmer" />
      </div>
    </div>
  );
}

export function StatRowSkeleton() {
  return (
    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-hidden>
      {Array.from({ length: 4 }).map((_, i) => (
        <div key={i} className="dashboard-panel rounded-lg border border-[#2a2d33] p-4">
          <div className="mb-3 h-3 w-16 rounded shimmer" />
          <div className="h-9 w-24 rounded shimmer" />
          <div className="mt-3 h-12 rounded shimmer" />
        </div>
      ))}
    </div>
  );
}

/** @deprecated use StatRowSkeleton */
export const GaugePanelSkeleton = StatRowSkeleton;
