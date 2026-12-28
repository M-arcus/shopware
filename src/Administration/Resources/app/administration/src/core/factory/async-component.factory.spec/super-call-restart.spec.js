/**
 * @sw-package framework
 */

import { ComponentFactory, mount, setupComponentFactoryHooks } from './native-block-condition.fixtures';

async function mountWithOverrides(base, ...overrides) {
    ComponentFactory.register('test-component', base);
    overrides.forEach((override) => ComponentFactory.override('test-component', override));

    return mount(await ComponentFactory.build('test-component'));
}

describe('core/factory/async-component.factory.ts - $super after an override skipped it', () => {
    setupComponentFactoryHooks();

    /**
     * Every second call skipped the override that returns without calling `$super`.
     * @characterization
     */
    it('runs every override of a method on each call', async () => {
        const wrapper = await mountWithOverrides(
            {
                template: '<div>{{ label("custom") }}, {{ label("custom") }}, {{ label("core") }}</div>',
                methods: {
                    label(type) {
                        return `base ${type}`;
                    },
                },
            },
            {
                methods: {
                    label(type) {
                        return type === 'custom' ? 'translated' : this.$super('label', type);
                    },
                },
            },
            {
                methods: {
                    label(type) {
                        return `outer ${this.$super('label', type)}`;
                    },
                },
            },
        );

        expect(wrapper.text()).toBe('outer translated, outer translated, outer base core');
    });

    /**
     * The setter of the inner override was skipped after it had returned early once.
     * @characterization
     */
    it('runs every override of a computed setter on each call', async () => {
        const wrapper = await mountWithOverrides(
            {
                template: '<button @click="total = 1; total = 1; total = 5">{{ log }}</button>',
                data() {
                    return { log: '' };
                },
                computed: {
                    total: {
                        get() {
                            return 0;
                        },
                        set(total) {
                            this.log += ` base ${total}`;
                        },
                    },
                },
            },
            {
                computed: {
                    total: {
                        get() {
                            return this.$super('total.get');
                        },
                        set(total) {
                            if (total < 2) {
                                this.log += ' ignored';
                                return;
                            }

                            this.$super('total.set', total);
                        },
                    },
                },
            },
            {
                computed: {
                    total: {
                        get() {
                            return this.$super('total.get');
                        },
                        set(total) {
                            this.$super('total.set', total);
                        },
                    },
                },
            },
        );

        await wrapper.trigger('click');

        expect(wrapper.text()).toBe('ignored ignored base 5');
    });

    /** @characterization */
    it('keeps the position of a running call that calls $super later', async () => {
        const wrapper = await mountWithOverrides(
            {
                template: '<button @click="save(); onConfirm(); save(); save(); onConfirm()">{{ log }}</button>',
                data() {
                    return { log: '' };
                },
                methods: {
                    save() {
                        this.log += ' saved';
                    },
                    onConfirm() {},
                },
            },
            {
                methods: {
                    save(confirmed) {
                        if (confirmed) {
                            this.$super('save');
                            return;
                        }

                        this.log += ' modal';
                    },
                    onConfirm() {
                        this.$super('save');
                    },
                },
            },
            {
                methods: {
                    save() {
                        this.$super('save');
                    },
                },
            },
        );

        await wrapper.trigger('click');

        expect(wrapper.text()).toBe('modal saved modal modal saved');
    });
});
