import { Component, type ErrorInfo, type ReactNode } from 'react';
import { ErrorView } from '@/components/shell/ErrorView';

/** Last-resort boundary: a render crash shows the 500 view instead of a blank page. */
export class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
    state = { failed: false };

    static getDerivedStateFromError(): { failed: boolean } {
        return { failed: true };
    }

    componentDidCatch(error: Error, info: ErrorInfo): void {
        console.error(error, info.componentStack);
    }

    render(): ReactNode {
        return this.state.failed ? <ErrorView status={500} /> : this.props.children;
    }
}
