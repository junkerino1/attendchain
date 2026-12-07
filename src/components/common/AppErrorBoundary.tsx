import React, { Component } from 'react';
import { ServerErrorPage } from '../../pages/errors/ServerErrorPage';

interface AppErrorBoundaryProps {
  children: React.ReactNode;
}

interface AppErrorBoundaryState {
  hasError: boolean;
  errorMessage: string | null;
  errorStack: string | null;
}

/**
 * Top-level React error boundary that catches unhandled render/lifecycle errors
 * and renders the standalone sketched Ant Design ServerErrorPage with recovery actions.
 */
export class AppErrorBoundary extends Component<AppErrorBoundaryProps, AppErrorBoundaryState> {
  state: AppErrorBoundaryState = {
    hasError: false,
    errorMessage: null,
    errorStack: null,
  };

  static getDerivedStateFromError(error: Error): AppErrorBoundaryState {
    return {
      hasError: true,
      errorMessage: error?.message || 'Unexpected rendering error',
      errorStack: error?.stack || null,
    };
  }

  componentDidCatch(error: Error, info: React.ErrorInfo): void {
    console.error('[AppErrorBoundary] Unhandled rendering error:', error, info);
    if (!this.state.errorStack && info.componentStack) {
      this.setState({ errorStack: info.componentStack });
    }
  }

  handleReset = (): void => {
    this.setState({
      hasError: false,
      errorMessage: null,
      errorStack: null,
    });
  };

  render(): React.ReactNode {
    if (this.state.hasError) {
      const { errorMessage, errorStack } = this.state;
      const errorDetail =
        errorStack && errorMessage && errorStack.includes(errorMessage)
          ? errorStack
          : [errorMessage, errorStack].filter((part): part is string => Boolean(part?.trim())).join('\n\n') ||
            null;

      return (
        <ServerErrorPage
          standalone
          statusCode={500}
          title="Unexpected application error"
          description="The portal encountered an unexpected rendering error. Your session data has been kept intact."
          errorDetail={errorDetail}
          onRetry={this.handleReset}
        />
      );
    }

    return this.props.children;
  }
}
