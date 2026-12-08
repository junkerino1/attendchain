import React from 'react';
import { ConfigProvider } from 'antd';

/** Shared Ant Design typography for the academic administration pages and dialogs. */
export const AcademicSurface: React.FC<React.PropsWithChildren> = ({ children }) => (
  <ConfigProvider theme={{ token: {
    fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
  } }}>
    <div className="course-directory academic-page">{children}</div>
  </ConfigProvider>
);
