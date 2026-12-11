-- Test article for the Joomla leg of the PoC: section background + 4 image elements.
-- Delete with: DELETE FROM joom_content WHERE alias='yooedge-poc';
INSERT INTO joom_content (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, modified_by,
  publish_up, images, urls, attribs, version, ordering, metakey, metadesc, access, hits, metadata, featured, language, note)
SELECT 'YOOedge PoC', 'yooedge-poc', '<p>YOOedge PoC.</p>',
'<!-- {"type":"layout","version":"5.0.56","children":[{"type":"section","props":{"image":"images/headers/walden-pond.jpg","image_size":"cover","image_position":"center-center"},"children":[{"type":"row","props":{"layout":"1-2,1-2"},"children":[{"type":"column","props":{},"children":[{"type":"image","props":{"image":"images/headers/blue-flower.jpg","image_width":600,"image_height":400}},{"type":"image","props":{"image":"images/headers/maple.jpg"}}]},{"type":"column","props":{},"children":[{"type":"image","props":{"image":"images/headers/raindrops.jpg","image_width":300,"image_height":300}},{"type":"image","props":{"image":"images/joomla_black.png","image_width":200}}]}]}]}]} -->',
  state, catid, NOW(), created_by, NOW(), modified_by, NOW(), images, urls, attribs, 1, 0, '', '', access, 0, metadata, 0, language, 'yooedge-images PoC'
FROM joom_content WHERE id=3;
