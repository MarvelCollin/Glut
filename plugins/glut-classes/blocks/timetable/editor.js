(function (blocks, element, components, blockEditor, serverSideRender, i18n) {
  var el = element.createElement;
  var __ = i18n.__;
  blocks.registerBlockType('glut/timetable', {
    edit: function (props) {
      return el(
        element.Fragment,
        null,
        el(
          blockEditor.InspectorControls,
          null,
          el(
            components.PanelBody,
            { title: __('Timetable', 'glut-classes') },
            el(components.RangeControl, {
              label: __('Days shown', 'glut-classes'),
              min: 1,
              max: 14,
              value: props.attributes.days,
              onChange: function (days) { props.setAttributes({ days: days }); }
            })
          )
        ),
        el('div', blockEditor.useBlockProps(), el(serverSideRender, { block: 'glut/timetable', attributes: props.attributes }))
      );
    },
    save: function () { return null; }
  });
})(window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.serverSideRender, window.wp.i18n);
