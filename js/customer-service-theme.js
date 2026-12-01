(function (root) {
    'use strict';
    var palettes = {
        qms:        { color: '#1558b0', soft: '#eff6ff', sectionBg: '#e3edfb', ink: '#ffffff', deep: '#0e3c7a', deepInk: '#ffffff', fade: '#c2d5ef', fadeHover: '#b1c9ea', fadeInk: '#0e3c7a' },
        ohsms:      { color: '#c2410c', soft: '#fff7ed', sectionBg: '#fbeae2', ink: '#ffffff', deep: '#882b08', deepInk: '#ffffff', fade: '#efc7b6', fadeHover: '#eab7a1', fadeInk: '#7c2707' },
        ems:        { color: '#15803d', soft: '#f0fdf4', sectionBg: '#e0f4e7', ink: '#ffffff', deep: '#0e582a', deepInk: '#ffffff', fade: '#bedec9', fadeHover: '#add5bb', fadeInk: '#0e582a' },
        pollution:  { color: '#0f766e', soft: '#f0fdfa', sectionBg: '#dff2f0', ink: '#ffffff', deep: '#0a514c', deepInk: '#ffffff', fade: '#b9dad7', fadeHover: '#a7d0cc', fadeInk: '#0a514c' },
        zed:        { color: '#475569', soft: '#f8fafc', sectionBg: '#e8edf3', ink: '#ffffff', deep: '#2e3948', deepInk: '#ffffff', fade: '#cbd2dc', fadeHover: '#bcc5d2', fadeInk: '#2e3948' },
        gold:       { color: '#d4af37', soft: '#fffbeb', sectionBg: '#faf2d7', ink: '#302500', deep: '#73580a', deepInk: '#ffffff', fade: '#f2e6bd', fadeHover: '#ecdcab', fadeInk: '#5c4607' },
        silver:     { color: '#cbd5e1', soft: '#f8fafc', sectionBg: '#edf1f6', ink: '#1e293b', deep: '#475569', deepInk: '#ffffff', fade: '#e2e8f0', fadeHover: '#d5dee9', fadeInk: '#1e293b' },
        bronze:     { color: '#b87942', soft: '#fff7ed', sectionBg: '#f6ebe0', ink: '#241407', deep: '#7a4d24', deepInk: '#ffffff', fade: '#ead4c0', fadeHover: '#e3c7ad', fadeInk: '#5c3818' },
        food:       { color: '#4d7c0f', soft: '#f7fee7', sectionBg: '#eaf3dd', ink: '#ffffff', deep: '#35570a', deepInk: '#ffffff', fade: '#cddab9', fadeHover: '#bfd0a6', fadeInk: '#35570a' },
        security:   { color: '#6d28d9', soft: '#f5f3ff', sectionBg: '#ede6fc', ink: '#ffffff', deep: '#4b1a99', deepInk: '#ffffff', fade: '#d5c1f4', fadeHover: '#c8aef1', fadeInk: '#4b1a99' },
        energy:     { color: '#a16207', soft: '#fefce8', sectionBg: '#f6eedc', ink: '#ffffff', deep: '#714405', deepInk: '#ffffff', fade: '#e4d1b5', fadeHover: '#dcc4a1', fadeInk: '#633b04' },
        automotive: { color: '#334155', soft: '#f1f5f9', sectionBg: '#e5e9ef', ink: '#ffffff', deep: '#1e293b', deepInk: '#ffffff', fade: '#c3cad3', fadeHover: '#b3bcc7', fadeInk: '#1e293b' },
        isi:        { color: '#4338ca', soft: '#eef2ff', sectionBg: '#e7e6fa', ink: '#ffffff', deep: '#2e2590', deepInk: '#ffffff', fade: '#c9c6ef', fadeHover: '#b9b5ea', fadeInk: '#2e2590' },
        ce:         { color: '#0369a1', soft: '#f0f9ff', sectionBg: '#e0eff8', ink: '#ffffff', deep: '#024870', deepInk: '#ffffff', fade: '#b8d5e5', fadeHover: '#a5c9dd', fadeInk: '#024870' },
        trade:      { color: '#9d174d', soft: '#fdf2f8', sectionBg: '#f8e5ed', ink: '#ffffff', deep: '#6f0f36', deepInk: '#ffffff', fade: '#e3bdcd', fadeHover: '#dbaac0', fadeInk: '#6f0f36' }
    };
    function theme(name, stage) {
        name = String(name || '').toLowerCase();
        stage = String(stage || '').toLowerCase();
        var key;
        if (/\bzed\b|zero defect/.test(name)) {
            key = 'zed';
            var grade = stage || name;
            if (/\bgold\b/.test(grade)) key = 'gold';
            else if (/\bsilver\b/.test(grade)) key = 'silver';
            else if (/\bbron[sz]e\b/.test(grade)) key = 'bronze';
        } else if (/45001|18001|\bohs(ms|as)?\b|occupational/.test(name)) key = 'ohsms';
        else if (/14001|\bems\b|environment/.test(name)) key = 'ems';
        else if (/\b(mpcb|cpcb|spcb)\b|pollution/.test(name)) key = 'pollution';
        else if (/9001|\bqms\b|quality management/.test(name)) key = 'qms';
        else if (/22000|\b(fsms|fssai|fssi|haccp)\b|food/.test(name)) key = 'food';
        else if (/27001|\bisms\b|information security/.test(name)) key = 'security';
        else if (/50001|energy/.test(name)) key = 'energy';
        else if (/16949|\biatf\b|automotive/.test(name)) key = 'automotive';
        else if (/\b(isi|bis)\b/.test(name)) key = 'isi';
        else if (/\b(ce|nsic)\b/.test(name)) key = 'ce';
        else if (/trade|copyright/.test(name)) key = 'trade';
        else {
            var hash = 0;
            for (var i = 0; i < name.length; i++) hash = ((hash * 31) + name.charCodeAt(i)) >>> 0;
            key = ['qms', 'pollution', 'security', 'ce', 'trade'][hash % 5];
        }
        var p = palettes[key];
        return {
            key: key,
            color: p.color,
            soft: p.soft,
            sectionBg: p.sectionBg,
            ink: p.ink,
            deep: p.deep,
            deepInk: p.deepInk,
            fade: p.fade,
            fadeHover: p.fadeHover,
            fadeInk: p.fadeInk
        };
    }
    if (typeof module === 'object' && module.exports) module.exports = theme;
    else root.customerServiceTheme = theme;
})(typeof window !== 'undefined' ? window : globalThis);
