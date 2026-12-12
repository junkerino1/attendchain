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
    colorInfo: isDark ? '#4096ff' : '#1677ff',
    colorInfoBg: isDark ? '#111d30' : '#eff6ff',
    colorInfoBgHover: isDark ? '#162845' : '#dbeafe',
    colorInfoBorder: isDark ? '#1d3a66' : '#bfdbfe',
    colorInfoBorderHover: isDark ? '#274d85' : '#93c5fd',
    colorInfoText: isDark ? '#69b1ff' : '#1d4ed8',
    colorInfoTextHover: isDark ? '#69b1ff' : '#1677ff',
    colorInfoTextActive: isDark ? '#4096ff' : '#1e40af',

    colorError: isDark ? '#ff6b7e' : '#c41230',
    colorErrorBg: isDark ? '#2a1418' : '#fff1f2',
    colorErrorBgHover: isDark ? '#381a20' : '#ffe4e6',
    colorErrorBorder: isDark ? '#5c2630' : '#fecdd3',
    colorErrorBorderHover: isDark ? '#7a3340' : '#fda4af',
    colorErrorText: isDark ? '#ff6b7e' : '#c41230',
    colorErrorTextHover: isDark ? '#ff8596' : '#e11d48',
    colorErrorTextActive: isDark ? '#ff4d66' : '#9f1239',

    colorSuccess: isDark ? '#5acb86' : '#1a7a39',
    colorSuccessBg: isDark ? '#13261b' : '#edfbf2',
    colorSuccessBgHover: isDark ? '#193324' : '#dcf7e6',
    colorSuccessBorder: isDark ? '#245238' : '#a3e4bc',
    colorSuccessBorderHover: isDark ? '#2f6d4a' : '#6ed397',
    colorSuccessText: isDark ? '#5acb86' : '#1a7a39',
    colorSuccessTextHover: isDark ? '#73d89a' : '#15803d',
    colorSuccessTextActive: isDark ? '#44b872' : '#14532d',

    colorWarning: isDark ? '#edb04a' : '#b45309',
    colorWarningBg: isDark ? '#291f11' : '#fffbeb',
    colorWarningBgHover: isDark ? '#362916' : '#fef3c7',
    colorWarningBorder: isDark ? '#59411e' : '#fde68a',
    colorWarningBorderHover: isDark ? '#755627' : '#fcd34d',
    colorWarningText: isDark ? '#edb04a' : '#b45309',
    colorWarningTextHover: isDark ? '#f2bf68' : '#d97706',
    colorWarningTextActive: isDark ? '#dfa036' : '#92400e',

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
    Tag: {
      defaultBg: isDark ? 'rgba(255, 255, 255, 0.08)' : '#f5f6f8',
      defaultColor: isDark ? 'rgba(255, 255, 255, 0.78)' : '#4b5563',
    },
  },
});
