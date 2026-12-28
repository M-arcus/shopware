/**
 * @sw-package framework
 */

import { mount } from '@vue/test-utils';
import metaInfoPlugin from 'src/app/plugin/meta-info.plugin';
import ComponentFactory from 'src/core/factory/async-component.factory';
import TemplateFactory from 'src/core/factory/template.factory';

const createComponent = ({ customComponent, customOptions } = {}) => {
    const baseComponent = {
        name: 'base-component',
        template: '<div></div>',
        ...customComponent,
    };

    return mount(baseComponent, {
        global: {
            plugins: [metaInfoPlugin],
        },
        ...customOptions,
    });
};

const registerPage = () => {
    ComponentFactory.register('base-page', {
        template: '<div></div>',
        metaInfo() {
            return { title: this.title };
        },
        computed: {
            title() {
                return 'Base title';
            },
        },
    });
};

const mountRegisteredPage = async (name) => {
    return createComponent({ customComponent: await ComponentFactory.build(name) });
};

describe('app/plugins/meta-info.plugin', () => {
    beforeEach(() => {
        ComponentFactory.getComponentRegistry().clear();
        ComponentFactory.getOverrideRegistry().clear();
        TemplateFactory.getTemplateRegistry().clear();
        TemplateFactory.getNormalizedTemplateRegistry().clear();
        ComponentFactory.markComponentTemplatesAsNotResolved();
    });

    afterEach(() => {
        document.title = '';
        metaInfoPlugin.pluginInstalled = false;
    });

    it('should throw a warning if the plugin gets registered twice', async () => {
        global.console.warn = jest.fn();
        metaInfoPlugin.install({ mixin: jest.fn() });

        createComponent();

        expect(global.console.warn).toHaveBeenCalledWith('[Meta Info Plugin]', 'This plugin is already installed');
        global.console.warn.mockReset();
    });

    it('should change the document title according to the metaInfo title', async () => {
        createComponent({
            customComponent: {
                metaInfo() {
                    return {
                        title: 'Jest title',
                    };
                },
            },
        });

        expect(document.title).toBe('Jest title');
    });

    it('should throw a warning if the metaInfo is an object', async () => {
        global.console.warn = jest.fn();
        createComponent({
            customComponent: {
                metaInfo: {
                    title: 'Jest title',
                },
            },
        });

        expect(document.title).toBe('');
        expect(global.console.warn).toHaveBeenCalledWith(
            '[Meta Info Plugin]',
            'Providing the metaInfo as an object is not supported anymore. Please use a function instead.',
        );
        global.console.warn.mockReset();
    });

    /**
     * An overridden page kept the title of the previous page, because the plugin only looked at the config of the
     * override. The order and customer lists were affected since core overrides them.
     * @regression
     * @see https://github.com/shopware/shopware/pull/15550
     */
    it('should use the metaInfo of the base component when an override defines none', async () => {
        document.title = 'Previous page';
        registerPage();
        ComponentFactory.override('base-page', {
            computed: {
                title() {
                    return `Overridden ${this.$super('title')}`;
                },
            },
        });

        await mountRegisteredPage('base-page');

        expect(document.title).toBe('Overridden Base title');
    });

    /**
     * Create pages extend their detail page and kept the title of the previous page for the same reason.
     * @regression
     * @see https://github.com/shopware/shopware/pull/15550
     */
    it('should use the metaInfo of the parent component when an extension defines none', async () => {
        document.title = 'Previous page';
        registerPage();
        ComponentFactory.extend('extended-page', 'base-page', {});

        await mountRegisteredPage('extended-page');

        expect(document.title).toBe('Base title');
    });

    /** @characterization */
    it('should prefer the metaInfo of an override over the one of the base component', async () => {
        registerPage();
        ComponentFactory.override('base-page', {
            metaInfo() {
                return { title: 'Override title' };
            },
        });

        await mountRegisteredPage('base-page');

        expect(document.title).toBe('Override title');
    });
});
