import { defineConfig } from 'vitepress'

const repository = 'https://github.com/opensolutions/snmp'

export default defineConfig({
  title: 'opensolutions/snmp',
  description: 'A PHP SNMP library for people who HATE SNMP, MIBs and OIDs!',

  // the site is at opensolutions.github.io/snmp/
  base: '/snmp/',
  cleanUrls: true,
  lastUpdated: true,

  themeConfig: {
    nav: [
      { text: 'Guide', link: '/getting-started' },
      { text: 'Vendors', link: '/vendors' },
      { text: 'Moving from OSS_SNMP', link: '/moving-from-oss-snmp' },
    ],

    sidebar: [
      {
        text: 'Guide',
        items: [
          { text: 'Getting started', link: '/getting-started' },
          { text: 'Devices', link: '/devices' },
          { text: 'Interfaces', link: '/interfaces' },
          { text: 'LAGs', link: '/lags' },
          { text: 'Transceivers', link: '/transceivers' },
          { text: 'Using the MIBs', link: '/mibs' },
          { text: 'Errors and timeouts', link: '/errors' },
          { text: 'Testing your application', link: '/testing' },
        ],
      },
      {
        text: 'Reference',
        items: [
          { text: 'Vendors', link: '/vendors' },
          { text: 'Moving from OSS_SNMP', link: '/moving-from-oss-snmp' },
          { text: 'Contributing', link: '/contributing' },
        ],
      },
    ],

    search: { provider: 'local' },
    outline: 'deep',
    socialLinks: [{ icon: 'github', link: repository }],
    editLink: { pattern: `${repository}/edit/main/docs/:path` },
  },
})
