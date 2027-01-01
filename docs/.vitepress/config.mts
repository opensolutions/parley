import { defineConfig } from 'vitepress'

const repository = 'https://github.com/opensolutions/parley'

export default defineConfig({
  title: 'Parley',
  description: 'Vendor and protocol independent access to switches, routers and other network devices, for PHP',

  // the site is at opensolutions.github.io/parley/
  base: '/parley/',
  cleanUrls: true,
  lastUpdated: true,

  themeConfig: {
    nav: [
      { text: 'Guide', link: '/introduction/getting-started' },
      { text: 'Nagios', link: '/nagios/getting-started' },
      { text: 'Vendors', link: '/reference/vendors' },
      { text: 'Moving from OSS_SNMP', link: '/reference/moving-from-oss-snmp' },
    ],

    sidebar: [
      {
        text: 'Introduction',
        collapsed: false,
        items: [
          { text: 'Getting started', link: '/introduction/getting-started' },
          { text: 'How it works', link: '/introduction/how-it-works' },
          { text: 'Arista eAPI', link: '/introduction/arista-eapi' },
          { text: 'Errors and timeouts', link: '/introduction/errors' },
        ],
      },
      {
        text: 'Hardware',
        collapsed: false,
        items: [
          { text: 'Devices', link: '/hardware/devices' },
          { text: 'Health', link: '/hardware/health' },
          { text: 'Inventory', link: '/hardware/inventory' },
          { text: 'Transceivers', link: '/hardware/transceivers' },
        ],
      },
      {
        text: 'Interfaces',
        collapsed: false,
        items: [
          { text: 'Interfaces', link: '/interfaces/interfaces' },
          { text: 'LAGs', link: '/interfaces/lags' },
        ],
      },
      {
        text: 'Switching',
        collapsed: false,
        items: [
          { text: 'VLANs', link: '/switching/vlans' },
          { text: 'MAC addresses', link: '/switching/mac-addresses' },
          { text: 'Spanning tree', link: '/switching/spanning-tree' },
          { text: 'Stacks and MLAG', link: '/switching/stacks-mlag' },
        ],
      },
      {
        text: 'Routing',
        collapsed: false,
        items: [
          { text: 'IP addresses and ARP', link: '/routing/ip-addresses' },
          { text: 'BGP', link: '/routing/bgp' },
          { text: 'OSPF, IS-IS and BFD', link: '/routing/ospf-isis-bfd' },
          { text: 'VRRP and HSRP', link: '/routing/vrrp' },
        ],
      },
      {
        text: 'The network',
        collapsed: false,
        items: [
          { text: 'Neighbours', link: '/network/neighbours' },
          { text: 'Network discovery', link: '/network/topology' },
        ],
      },
      {
        text: 'Monitoring',
        collapsed: false,
        items: [
          { text: 'What is wrong', link: '/monitoring/problems' },
          { text: 'Rates and graphs', link: '/monitoring/rates' },
        ],
      },
      {
        text: 'Nagios',
        collapsed: false,
        items: [
          { text: 'Getting started', link: '/nagios/getting-started' },
          { text: 'Configuring Nagios', link: '/nagios/configuration' },
          { text: 'The checks', link: '/nagios/checks' },
        ],
      },
      {
        text: 'Going further',
        collapsed: false,
        items: [
          { text: 'Using the MIBs', link: '/advanced/mibs' },
          { text: 'Changing a device', link: '/advanced/changing-a-device' },
          { text: 'Testing your application', link: '/advanced/testing' },
        ],
      },
      {
        text: 'Reference',
        collapsed: false,
        items: [
          { text: 'Vendors', link: '/reference/vendors' },
          { text: 'Moving from OSS_SNMP', link: '/reference/moving-from-oss-snmp' },
          { text: 'Contributing', link: '/reference/contributing' },
        ],
      },
    ],

    search: { provider: 'local' },
    outline: 'deep',
    socialLinks: [{ icon: 'github', link: repository }],
    editLink: { pattern: `${repository}/edit/main/docs/:path` },
  },
})
