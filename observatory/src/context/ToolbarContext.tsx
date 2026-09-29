import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react';

interface ToolbarContextValue {
  toolbar: ReactNode;
  setToolbar: (node: ReactNode) => void;
  clearToolbar: () => void;
}

const ToolbarContext = createContext<ToolbarContextValue | null>(null);

export function ToolbarProvider({ children }: { children: ReactNode }) {
  const [toolbar, setToolbarState] = useState<ReactNode>(null);

  const setToolbar = useCallback((node: ReactNode) => {
    setToolbarState(node);
  }, []);

  const clearToolbar = useCallback(() => {
    setToolbarState(null);
  }, []);

  const value = useMemo(
    () => ({ toolbar, setToolbar, clearToolbar }),
    [toolbar, setToolbar, clearToolbar],
  );

  return <ToolbarContext.Provider value={value}>{children}</ToolbarContext.Provider>;
}

/** Mount page-specific controls (time range, refresh) into the TopBar. */
export function usePageToolbar(node: ReactNode) {
  const ctx = useContext(ToolbarContext);

  useEffect(() => {
    if (!ctx) return;
    ctx.setToolbar(node);
    return () => ctx.clearToolbar();
  }, [ctx, node]);
}

export function useToolbarSlot(): ReactNode {
  return useContext(ToolbarContext)?.toolbar ?? null;
}
