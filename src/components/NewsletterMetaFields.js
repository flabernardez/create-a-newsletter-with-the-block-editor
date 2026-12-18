import { Fragment, useState, useEffect } from '@wordpress/element';
import { PluginDocumentSettingPanel } from '@wordpress/edit-post';
import { TextareaControl, TextControl, FormTokenField, SelectControl, Button, ExternalLink, ColorPalette, BaseControl, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import { __ } from '@wordpress/i18n';

const NewsletterMetaFields = () => {
    // Get the current post type
    const postType = useSelect((select) => {
        return select('core/editor').getCurrentPostType();
    }, []);

    // Only show for newsletter post type
    if (postType !== 'newsletter') {
        return null;
    }

    // Get meta data
    const [meta, setMeta] = useEntityProp('postType', postType, 'meta');
    const [isReady, setIsReady] = useState(false);

    // Wait for meta to be available
    useEffect(() => {
        if (meta) {
            setIsReady(true);
        }
    }, [meta]);

    if (!isReady) {
        return null;
    }

    // Extract meta values with defaults
    const {
        canwbe_intro_message: introMessage = '',
        canwbe_unsubscribe_message: unsubscribeMessage = '',
        canwbe_show_featured_image: showFeaturedImage = false,
        canwbe_recipient_roles: recipientRoles = [],
        canwbe_email_design: emailDesign = {}
    } = meta;

    // Update meta function
    const updateMeta = (key, value) => {
        setMeta({
            ...meta,
            [key]: value
        });
    };

    // Get roles from localized script
    const availableRoles = window.canwbeRoles || [];
    const roleSuggestions = availableRoles.map(role => role.label);

    // Convert role values to labels for display
    const selectedRoleLabels = availableRoles
        .filter(role => recipientRoles.includes(role.value))
        .map(role => role.label);

    // Get translatable help text from config
    const helpTextRoles = window.canwbeConfig?.i18n?.helpTextRoles || __('Separate with commas or Enter key.', 'create-a-newsletter-with-the-block-editor');

    // Design options: the global settings apply unless this newsletter overrides them
    const design = window.canwbeConfig?.design || {};
    const fontOptions = [
        { value: '', label: __('Use the global design', 'create-a-newsletter-with-the-block-editor') },
        ...(design.fonts || []).filter(font => font.value !== 'theme')
    ];
    const designDefaults = design.defaults || {};
    const hasCustomDesign = Object.keys(emailDesign || {}).length > 0;

    const updateDesign = (key, value) => {
        const next = { ...(emailDesign || {}) };

        if (value === '' || value === null) {
            delete next[key];
        } else {
            next[key] = String(value);
        }

        updateMeta('canwbe_email_design', next);
    };

    const designNumberField = (key, label, step = '1') => (
        <TextControl
            label={label}
            type="number"
            step={step}
            value={emailDesign?.[key] ?? ''}
            placeholder={designDefaults[key] ?? ''}
            onChange={(value) => updateDesign(key, value)}
        />
    );

    // Theme palette, so colours match the site and can still be overridden freely.
    const palette = design.palette || [];

    // A stored colour can be a palette slug; ColorPalette needs the actual colour.
    const resolveColor = (value) => {
        if (!value) {
            return undefined;
        }
        const preset = palette.find((color) => color.slug === value);
        return preset ? preset.color : value;
    };

    const designColorField = (key, label) => (
        <BaseControl
            id={`canwbe-${key}`}
            label={label}
            help={__('Leave it unset to use the global design.', 'create-a-newsletter-with-the-block-editor')}
        >
            <ColorPalette
                colors={palette}
                value={resolveColor(emailDesign?.[key])}
                onChange={(value) => updateDesign(key, value ?? '')}
                clearable
                enableAlpha={false}
            />
        </BaseControl>
    );

    const designSelectField = (key, label, options) => (
        <SelectControl
            label={label}
            value={emailDesign?.[key] ?? ''}
            options={[
                { value: '', label: __('Use the global design', 'create-a-newsletter-with-the-block-editor') },
                ...options,
            ]}
            onChange={(value) => updateDesign(key, value)}
        />
    );

    return (
        <Fragment>
        <PluginDocumentSettingPanel
            name="canwbe-meta-fields-panel"
            title={__('Newsletter Settings', 'create-a-newsletter-with-the-block-editor')}
            className="canwbe-meta-fields-panel"
        >
            <ToggleControl
                label={__('Show the featured image in the email', 'create-a-newsletter-with-the-block-editor')}
                checked={!!showFeaturedImage}
                onChange={(value) => updateMeta('canwbe_show_featured_image', value)}
                help={__('Shown above the title, as when the newsletter is published on the web.', 'create-a-newsletter-with-the-block-editor')}
                __nextHasNoMarginBottom
            />

            <TextareaControl
                label={__('Intro Message', 'create-a-newsletter-with-the-block-editor')}
                value={introMessage}
                onChange={(value) => updateMeta('canwbe_intro_message', value)}
                help={__('Message that appears at the beginning of the newsletter. Leave blank for no message.', 'create-a-newsletter-with-the-block-editor')}
            />

            <TextControl
                label={__('Unsubscribe Message', 'create-a-newsletter-with-the-block-editor')}
                value={unsubscribeMessage}
                onChange={(value) => updateMeta('canwbe_unsubscribe_message', value)}
                help={__('Message for the unsubscribe link.', 'create-a-newsletter-with-the-block-editor')}
            />

            <FormTokenField
                label={__('Recipient Roles', 'create-a-newsletter-with-the-block-editor')}
                value={selectedRoleLabels}
                suggestions={roleSuggestions}
                onChange={(selectedLabels) => {
                    // Convert labels back to values
                    const selectedValues = availableRoles
                        .filter(role => selectedLabels.includes(role.label))
                        .map(role => role.value);

                    updateMeta('canwbe_recipient_roles', selectedValues);
                }}
                help={helpTextRoles}
            />
        </PluginDocumentSettingPanel>

        <PluginDocumentSettingPanel
            name="canwbe-design-panel"
            title={__('Email Design', 'create-a-newsletter-with-the-block-editor')}
            className="canwbe-design-panel"
            initialOpen={false}
        >
            <p>
                {__('Leave the fields empty to use the global design.', 'create-a-newsletter-with-the-block-editor')}
                {' '}
                {design.settingsUrl && (
                    <ExternalLink href={design.settingsUrl}>
                        {__('Edit the global design', 'create-a-newsletter-with-the-block-editor')}
                    </ExternalLink>
                )}
            </p>

            <SelectControl
                label={__('Font family', 'create-a-newsletter-with-the-block-editor')}
                value={emailDesign?.font_family ?? ''}
                options={fontOptions}
                onChange={(value) => updateDesign('font_family', value)}
            />

            <SelectControl
                label={__('Heading font family', 'create-a-newsletter-with-the-block-editor')}
                value={emailDesign?.heading_font_family ?? ''}
                options={fontOptions}
                onChange={(value) => updateDesign('heading_font_family', value)}
            />

            {designNumberField('font_size', __('Paragraph size (px)', 'create-a-newsletter-with-the-block-editor'))}
            {designNumberField('line_height', __('Line height', 'create-a-newsletter-with-the-block-editor'), '0.05')}
            {designNumberField('paragraph_spacing', __('Space between paragraphs (px)', 'create-a-newsletter-with-the-block-editor'))}
            {designNumberField('content_width', __('Maximum content width (px)', 'create-a-newsletter-with-the-block-editor'))}

            {hasCustomDesign && (
                <Button
                    variant="secondary"
                    onClick={() => updateMeta('canwbe_email_design', {})}
                >
                    {__('Reset to the global design', 'create-a-newsletter-with-the-block-editor')}
                </Button>
            )}
        </PluginDocumentSettingPanel>

        <PluginDocumentSettingPanel
            name="canwbe-links-panel"
            title={__('Link style (web and email)', 'create-a-newsletter-with-the-block-editor')}
            className="canwbe-links-panel"
            initialOpen={false}
        >
            <p>
                {__('These styles apply both to the web view and to the email that is sent.', 'create-a-newsletter-with-the-block-editor')}
            </p>

            {designColorField('link_color', __('Link color', 'create-a-newsletter-with-the-block-editor'))}

            {designSelectField('link_font_weight', __('Font weight', 'create-a-newsletter-with-the-block-editor'), [
                { value: 'normal', label: __('Normal', 'create-a-newsletter-with-the-block-editor') },
                { value: 'bold', label: __('Bold', 'create-a-newsletter-with-the-block-editor') },
            ])}

            {designSelectField('link_text_decoration', __('Underline', 'create-a-newsletter-with-the-block-editor'), [
                { value: 'none', label: __('No underline', 'create-a-newsletter-with-the-block-editor') },
                { value: 'underline', label: __('Standard underline', 'create-a-newsletter-with-the-block-editor') },
            ])}

            {designNumberField('link_underline_width', __('Bottom line thickness (px)', 'create-a-newsletter-with-the-block-editor'))}
            {designColorField('link_underline_color', __('Bottom line color', 'create-a-newsletter-with-the-block-editor'))}
            {designColorField('link_background_color', __('Background color', 'create-a-newsletter-with-the-block-editor'))}
        </PluginDocumentSettingPanel>
        </Fragment>
    );
};

export default NewsletterMetaFields;
