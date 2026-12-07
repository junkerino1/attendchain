import React from 'react';
import ReactDOM from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { StyleProvider } from '@ant-design/cssinjs';
import { App as AntApp, ConfigProvider } from 'antd';
import { App } from './App';
import { AppErrorBoundary } from './components/common/AppErrorBoundary';
import { ThemeProvider, useTheme } from './context/ThemeContext';
import { AuthProvider } from './context/AuthContext';
import { RoleProvider } from './context/RoleContext';
import { ToastProvider } from './context/ToastContext';
import { getAntdTheme } from './theme/antdTheme';
import { pwaService } from './services/pwaService';
import './index.css';

// Initialize Progressive Web App services
pwaService.register();

const AntdThemeBridge: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { isDark } = useTheme();
  return (
    <ConfigProvider theme={getAntdTheme(isDark)}>
      <AntApp className="min-h-full">{children}</AntApp>
    </ConfigProvider>
  );
};

ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <StyleProvider layer>
      <BrowserRouter>
        <ThemeProvider>
          <AntdThemeBridge>
            <AuthProvider>
              <RoleProvider>
                <ToastProvider>
                  <AppErrorBoundary>
                    <App />
                  </AppErrorBoundary>
                </ToastProvider>
              </RoleProvider>
            </AuthProvider>
          </AntdThemeBridge>
        </ThemeProvider>
      </BrowserRouter>
    </StyleProvider>
  </React.StrictMode>
);
