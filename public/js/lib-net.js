'use strict';

var lib = lib || {}
lib.net = lib.net || {}

lib.net.type = {
    isIpv4: function (host) {
        const parts = String(host).split('.');
        return parts.length === 4 &&
            parts.every((part) => {
                if (!/^(0|[1-9][\d+]{0,2})$/.test(part)) return false;
                const num = Number(part);
                return num >= 0 && num <= 255;
            });
    },
    isCidr: function (host) {
        const parts = String(host).split('/');
        if (parts.length !== 2 &&
            !this.isIpv4(parts[0])) {
            return false;
        }
        const num = Number(parts[1]);
        return num >= 0 && num <= 32;
    },
    isNetwork: function (host) {
        const parts = String(host).split('/');
        return parts.length == 2 &&
            this.isIpv4(parts[0]) &&
            this.isIpv4(parts[1]);
    }
}

lib.net.calc = {
    ipToInt: function (ip) {
        return ip.split('.').reduce((acc, octet) => (acc << 8) + Number(octet), 0) >>> 0;
    },

    isIpInCidrSubnet: function (ip, cidr) {
        const [subnet, maskBitsStr] = cidr.split('/');
        const maskBits = Number(maskBitsStr);
        const mask = maskBits === 0 ? 0 : (~0 << (32 - maskBits)) >>> 0;

        return (this.ipToInt(ip) & mask) === (this.ipToInt(subnet) & mask);
    },
    isIpInSubnet: function (ip, subnet) {
        const [net, mask] = subnet.split('/');
        const maskInt = this.ipToInt(mask);
        return (this.ipToInt(ip) & maskInt) === (this.ipToInt(net) & maskInt);
    }
}

lib.net.match = function (host, domain) {
    const _helpers = {
        matchDomain: function (host, domain) {
            domain = String(domain || '');  // всегда строка
            if (!domain) { return false; }
            if (domain.indexOf('*') !== -1 || domain.indexOf('?') !== -1) {
                var re = new RegExp('^' + domain.replace(/[.+^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*').replace(/\?/g, '.') + '$', 'i');
                return re.test(host);
            }
            if (domain[0] == '.') {
                return host.slice(-domain.length) === domain;
            } else {
                return host === domain;
            }
        },
        matchIp: function (ip, domain) {
            if (lib.net.type.isNetwork(domain)) {
                return lib.net.calc.isIpInSubnet(ip, domain);
            }
            if (lib.net.type.isCidr(domain)) {
                return lib.net.calc.isIpInCidrSubnet(ip, domain);
            }
            if (lib.net.type.isIpv4(domain)) {
                return ip == domain;
            }
            return false;
        },
    }

    switch (true) {
        case lib.net.type.isIpv4(host):
            return _helpers.matchDomain(host, domain) || _helpers.matchIp(host, domain);
        default:
            return _helpers.matchDomain(host, domain);
    };

}