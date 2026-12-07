import { theme } from 'antd';
import type { ThemeConfig } from 'antd';

/**
 * Ant Design v6 Theme Configuration
 * Crisp white admin panel by default; clean dark-neutral surface palette when dark mode is enabled.
 */
export const getAntdTheme = (isDark: boolean): ThemeConfig => ({
  algorithm: isDark ? theme.darkAlgorithm : theme.defaultAlgorithm,
  token: {
    colorPrimary: '#1677ff',
    colorInfo: '#1677ff',
    colorError: isDark ? '#ff6b7e' : '#c41230',
    colorSuccess: isDark ? '#5acb86' : '#1a7a39',
    colorWarning: isDark ? '#edb04a' : '#d97706',
    fontFamily:
      "'IBM Plex Sans Variable', 'IBM Plex Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
    fontFamilyCode: "'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace",
    fontSize: 14,
    borderRadius: 6,
    borderRadiusLG: 8,
    colorBgLayout: isDark ? '#0a0a0a' : '#f5f5f5',
    colorBgContainer: isDark ? '#141414' : '#ffffff',
    colorBgElevated: isDark ? '#1f1f1f' : '#ffffff',
    colorBorder: isDark ? '#424242' : '#d9d9d9',
    colorBorderSecondary: isDark ? '#303030' : '#f0f0f0',
    colorText: isDark ? 'rgba(255, 255, 255, 0.88)' : 'rgba(0, 0, 0, 0.88)',
    colorTextSecondary: isDark ? 'rgba(255, 255, 255, 0.65)' : 'rgba(0, 0, 0, 0.65)',
    colorTextTertiary: isDark ? 'rgba(255, 255, 255, 0.45)' : 'rgba(0, 0, 0, 0.45)',
  },
  components: {
    Layout: {
      siderBg: isDark ? '#141414' : '#ffffff',
      lightSiderBg: '#ffffff',
      headerBg: isDark ? '#141414' : '#ffffff',
      headerColor: isDark ? 'rgba(255, 255, 255, 0.88)' : 'rgba(0, 0, 0, 0.88)',
      headerHeight: 64,
      headerPadding: '0 24px',
      bodyBg: isDark ? '#0a0a0a' : '#f5f5f5',
      triggerBg: isDark ? '#1f1f1f' : '#ffffff',
      lightTriggerBg: '#ffffff',
      triggerColor: isDark ? 'rgba(255, 255, 255, 0.88)' : 'rgba(0, 0, 0, 0.88)',
      lightTriggerColor: 'rgba(0, 0, 0, 0.88)',
    },
    Menu: {
      itemBg: 'transparent',
      itemSelectedBg: isDark ? '#111a2c' : '#e6f4ff',
      itemSelectedColor: isDark ? '#4096ff' : '#1677ff',
      itemHoverBg: isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(0, 0, 0, 0.04)',
      activeBarBorderWidth: 0,
      itemBorderRadius: 6,
      groupTitleFontSize: 12,
      groupTitleColor: isDark ? 'rgba(255, 255, 255, 0.45)' : 'rgba(0, 0, 0, 0.45)',
      darkItemBg: '#141414',
      darkPopupBg: '#1f1f1f',
      darkSubMenuItemBg: '#141414',
      darkItemSelectedBg: '#111a2c',
      darkItemSelectedColor: '#4096ff',
      darkItemHoverBg: 'rgba(255, 255, 255, 0.06)',
      darkGroupTitleColor: 'rgba(255, 255, 255, 0.45)',
    },
    Card: {
      headerFontSize: 15,
      paddingLG: 20,
      bodyPadding: 20,
    },
    Table: {
      headerBg: isDark ? '#1f1f1f' : '#fafafa',
      headerColor: isDark ? 'rgba(255, 255, 255, 0.88)' : 'rgba(0, 0, 0, 0.88)',
      borderColor: isDark ? '#303030' : '#f0f0f0',
      rowHoverBg: isDark ? '#1f1f1f' : '#fafafa',
    },
    Tabs: {
      itemColor: isDark ? 'rgba(255, 255, 255, 0.65)' : 'rgba(0, 0, 0, 0.65)',
      itemHoverColor: isDark ? '#4096ff' : '#1677ff',
      itemSelectedColor: isDark ? '#4096ff' : '#1677ff',
      inkBarColor: isDark ? '#4096ff' : '#1677ff',
    },
    Breadcrumb: {
      fontSize: 13,
    },
  },
});
